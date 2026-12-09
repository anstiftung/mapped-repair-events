class RowMarker {
    constructor() {
        this.rowMarkerCheckboxSelector = 'input.row-marker[type="checkbox"]';
        this.rowMarkerAllCheckboxSelector = 'input#row-marker-all';
    }

    init() {
        // Handle "select all" checkbox
        $(this.rowMarkerAllCheckboxSelector).on('click', (e) => this.handleSelectAllClick(e.target));

        // Handle individual row checkbox clicks
        $('table.list').find(this.rowMarkerCheckboxSelector).on('click', (e) => {
            const row = $(e.target).closest('tr');
            row.toggleClass('selected');
        });

        // Update action buttons on any checkbox change
        $([this.rowMarkerCheckboxSelector, this.rowMarkerAllCheckboxSelector].join(',')).on('click', 
            () => this.updateObjectSelectionActionButtons());

        // Handle action button clicks
        $('.selectable-action').on('click', (e) => this.handleActionButtonClick(e));
        
        // Store original button labels as data attributes
        $('.selectable-action').each((_, btn) => {
            $(btn).data('original-label', $(btn).text().trim());
        });
    }

    handleSelectAllClick(checkbox) {
        if (checkbox.checked) {
            // Select all visible and enabled checkboxes
            const rows = $(this.rowMarkerCheckboxSelector + ':not(:checked):not(:disabled)');
            rows.each((_, row) => {
                if ($(row).closest('tr').css('display') !== 'none') {
                    $(row).prop('checked', true);
                    $(row).closest('tr').addClass('selected');
                }
            });
        } else {
            // Deselect all checked checkboxes
            const rows = $(this.rowMarkerCheckboxSelector + ':checked');
            rows.prop('checked', false);
            rows.closest('tr').removeClass('selected');
        }
    }

    handleActionButtonClick(event) {
        const button = $(event.target);
        
        if (button.hasClass('disabled')) {
            return;
        }

        const selectedIds = this.getSelectedIds();

        if (button.data('yes-no')) {
            this.handleYesNoAction(button, selectedIds);
        } else {
            this.handleConfirmAction(button, selectedIds);
        }
    }

    getSelectedIds() {
        return $('table.list').find(this.rowMarkerCheckboxSelector + ':checked').closest('tr').map(function() {
            return parseInt($(this).find('td.id').text());
        }).get();
    }

    /**
     * Confirm dialog, then redirects to action url with selected ids
     */
    handleConfirmAction(button, selectedIds) {
        const newUrl = button.data('url') + '?selectedIds=' + selectedIds.join(',');
        Swal.fire({
            ...MappedRepairEvents.Helper.getSwalDefaultProps(),
            html: `Möchtest du die Aktion <b>${this.getOriginalButtonLabel(button)}</b> wirklich ausführen?<br />Ausgewählte Zeilen: ${selectedIds.length}`,
            showCancelButton: true,
            confirmButtonText: 'Ja',
            cancelButtonText: 'Abbrechen',
        }).then(function(result) {
            if (result.isConfirmed) {
                window.location.href = newUrl;
            }
        });
    }

    /**
     * Yes / No / Cancel dialog, then POSTs selected ids with value 1 (yes) or 0 (no)
     */
    handleYesNoAction(button, selectedIds) {
        Swal.fire({
            ...MappedRepairEvents.Helper.getSwalDefaultProps(),
            html: `<b>${this.getOriginalButtonLabel(button)}</b> für die ausgewählten Zeilen setzen?<br />Ausgewählte Zeilen: ${selectedIds.length}`,
            showDenyButton: true,
            showCancelButton: true,
            confirmButtonText: 'Ja',
            denyButtonText: 'Nein',
            cancelButtonText: 'Abbrechen',
        }).then(function(result) {
            if (result.isConfirmed || result.isDenied) {
                MappedRepairEvents.Helper.submitPostForm(button.data('url'), {
                    selectedIds: selectedIds.join(','),
                    value: result.isConfirmed ? 1 : 0,
                });
            }
        });
    }

    /**
     * Updates action buttons based on selection state
     */
    updateObjectSelectionActionButtons() {
        const buttons = $('.selectable-action');
        const selectedCount = $('table.list').find(this.rowMarkerCheckboxSelector + ':checked').length;
        const anySelected = selectedCount > 0;

        buttons.each((_, element) => {
            const button = $(element);
            
            if (anySelected) {
                MappedRepairEvents.Helper.enableButton(button);
                // Update label with selected count
                button.text(`${this.getOriginalButtonLabel(button)} (${selectedCount})`);
            } else {
                MappedRepairEvents.Helper.disableButton(button);
                // Reset to original label
                button.text(this.getOriginalButtonLabel(button));
            }
        });
    }
    
    /**
     * Gets the original button label without the count suffix
     */
    getOriginalButtonLabel(button) {
        return $(button).data('original-label') || button.text().replace(/ \(\d+\)$/, '');
    }
};

// Initialize when document is ready
$(document).ready(() => {
    window.rowMarker = new RowMarker();
});
