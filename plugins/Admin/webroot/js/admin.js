
MappedRepairEvents.Admin = {

    init : function() {
        MappedRepairEvents.Helper.bindFlashMessageCancelButton();
        MappedRepairEvents.Helper.beautifyDropdowns();
        MappedRepairEvents.Helper.bindEditEventSeriesLinks();
        MappedRepairEvents.Helper.bindDeleteEventButton();
        new RowMarker().init()
    },

    bindMoveWorknews: function() {
        $('a.move-worknews-button').click(function() {
            var button = $(this);
            var createSelect = function(options) {
                var select = $('<select class="swal2-select" style="width:100%;" />');
                select.append($('<option value="" />').text('Bitte auswählen'));
                options.forEach(function(option) {
                    select.append($('<option />').val(option[0]).text(option[1]));
                });
                return select;
            };
            var sourceSelect = createSelect(button.data('source-workshops'));
            sourceSelect.val(String(button.data('selected-source-workshop-uid') || ''));
            if (sourceSelect.val() === null) {
                sourceSelect.val('');
            }
            var targetSelect = createSelect(button.data('target-workshops'));
            var field = function(label, select) {
                return $('<div style="margin-bottom:20px;" />').append($('<label style="display:block;margin-bottom:5px;" />').text(label), select);
            };
            var preview = $('<div />');
            var updatePreview = function() {
                var source = sourceSelect.val();
                var target = targetSelect.val();
                preview.text('');
                if (!source || !target || source === target) {
                    return;
                }
                MappedRepairEvents.Helper.ajaxCall('/admin/worknews/ajaxGetMoveCounts', {sourceWorkshopUid: source, targetWorkshopUid: target}, {
                    method: 'GET',
                    onOk: function(data) {
                        if (source !== sourceSelect.val() || target !== targetSelect.val()) {
                            return;
                        }
                        var text = data.moveCount + ' Abos werden umgezogen.';
                        if (data.deleteCount > 0) {
                            text += ' ' + data.deleteCount + ' Abos werden gelöscht, weil sie bei der neuen Initiative bereits vorhanden sind.';
                        }
                        preview.text(text);
                    },
                    onError: function() {},
                });
            };
            sourceSelect.on('change', updatePreview);
            targetSelect.on('change', updatePreview);

            Swal.fire({
                ...MappedRepairEvents.Helper.getSwalDefaultProps(),
                title: 'Abos umziehen',
                html: $('<div style="text-align:left;" />').append(
                    field('Von', sourceSelect),
                    field('Nach', targetSelect),
                    preview,
                )[0],
                didOpen: function() {
                    $([sourceSelect[0], targetSelect[0]]).select2({dropdownParent: $(Swal.getContainer()), width: '100%'});
                },
                showCancelButton: true,
                confirmButtonText: 'Umziehen',
                cancelButtonText: 'Abbrechen',
                preConfirm: function() {
                    if (!sourceSelect.val() || !targetSelect.val() || sourceSelect.val() === targetSelect.val()) {
                        Swal.showValidationMessage('Bitte zwei verschiedene Initiativen auswählen.');
                        return false;
                    }
                    return true;
                },
            }).then(function(result) {
                if (result.isConfirmed) {
                    MappedRepairEvents.Helper.submitPostForm('/admin/worknews/moveAll', {
                        sourceWorkshopUid: sourceSelect.val(),
                        targetWorkshopUid: targetSelect.val(),
                    });
                }
            });
        });
    },

    bindDelete: function(deleteMethod) {
        $('a.delete-link').click(function() {
            var linkedButton = $(this);
            var id = $(this).attr('id').replace('delete-link-', '');
            var objectType = $(this).attr('data-object-type');
            Swal.fire({
                ...MappedRepairEvents.Helper.getSwalDefaultProps(),
                html: 'Möchtest du dieses Objekt wirklich löschen? ID ' + id,
                showCancelButton: true,
                confirmButtonText: 'L\u00f6schen',
                cancelButtonText: 'Abbrechen',
            }).then(function(result) {
                if (result.isConfirmed) {
                    MappedRepairEvents.Admin.deleteAppObject(linkedButton, id, deleteMethod, objectType);
                }
            });
        });
    },

    deleteAppObject : function(linkedButton, id, deleteMethod, objectType) {
        MappedRepairEvents.Helper.ajaxCall(
            deleteMethod,
            {
                id: id,
                object_type: objectType,
            },
            {
                onOk : function(data) {
                    linkedButton.closest('tr').animate( { opacity: 'toggle'}, 'fast', function() {});
                },
                onError : function(data) {
                    alert(data.msg);
                }
            }
        );

    }

};
