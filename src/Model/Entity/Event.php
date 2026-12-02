<?php
declare(strict_types=1);
namespace App\Model\Entity;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Entity;
use JsonSerializable;

class Event extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => true,
        'uid' => false,
        'owner' => false,
        'workshop_uid' => false,
        'series_uid' => false,
        'created' => false,
        'updated' => false,
        'updated_by' => false,
        'currently_updated_by' => false,
        'currently_updated_start' => false,
    ];


    public const array ADDRESS_FIELDS = ['strasse', 'zip', 'ort', 'land', 'use_custom_coordinates'];

    // derived from address (or from coordinates if use_custom_coordinates is set)
    public const array GEO_FIELDS = ['lat', 'lng', 'province_id'];

    /**
     * dirty fields whose value really changed
     * (form data also marks unchanged fields as dirty, e.g. null => '' or the reloaded categories)
     * associations (e.g. categories) have to be loaded before patching - otherwise there is no original value to compare
     * @return list<string>
     */
    public function getChangedFields(): array
    {
        return array_values(array_filter(
            $this->getDirty(),
            fn(string $field): bool => self::normalizeForComparison($this->getOriginal($field)) !== self::normalizeForComparison($this->get($field)),
        ));
    }

    /**
     * address or custom coordinates changed
     */
    public function isLocationChanged(): bool
    {
        $locationFields = self::ADDRESS_FIELDS;
        if (!empty($this->get('use_custom_coordinates'))) {
            $locationFields = [...$locationFields, 'lat', 'lng'];
        }
        return array_intersect($this->getChangedFields(), $locationFields) !== [];
    }

    /**
     * only really changed fields are saved
     * geo data is recalculated on every save - it is only taken over if the location changed
     */
    public function clearUnchangedDirtyFields(): void
    {
        $unchangedFields = array_diff($this->getDirty(), $this->getChangedFields());
        if (!$this->isLocationChanged()) {
            foreach (array_intersect(self::GEO_FIELDS, $this->getDirty()) as $geoField) {
                $this->set($geoField, $this->getOriginal($geoField));
                $unchangedFields[] = $geoField;
            }
        }
        foreach ($unchangedFields as $field) {
            $this->setDirty($field, false);
        }
    }

    private static function normalizeForComparison(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (is_array($value)) {
            // associated entities (e.g. categories) are compared by their ids
            $normalized = array_map(
                static fn(mixed $item): mixed => $item instanceof EntityInterface ? ($item->get('id') ?? $item->get('uid')) : self::normalizeForComparison($item),
                $value,
            );
            sort($normalized);
            return $normalized;
        }
        if ($value instanceof JsonSerializable) {
            return json_encode($value);
        }
        if (is_scalar($value)) {
            return (string)$value;
        }
        return $value;
    }

}
