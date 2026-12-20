<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Base of every master data list. The list's columns come from config/master_data.php, so a subclass
 * only names its list and table. Master data is soft-deleted (documents keep pointing at it) and audited.
 */
abstract class MasterModel extends Model
{
    use Auditable, SoftDeletes;

    /** Key in config('master_data.lists'). */
    public const LIST = '';

    /** @return list<string> */
    public function getFillable(): array
    {
        return array_keys(config('master_data.lists.'.static::LIST.'.columns'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        $casts = [];

        foreach (config('master_data.lists.'.static::LIST.'.columns') as $name => $column) {
            $cast = ['bool' => 'boolean', 'int' => 'integer', 'ref' => 'integer'][$column['type']] ?? null;

            if ($cast !== null) {
                $casts[$name] = $cast;
            }
        }

        return $casts;
    }

    /** A short text for pick lists: "code name". */
    public function label(): string
    {
        $text = $this->name ?? $this->description ?? '';

        return trim(($this->code ?? '').' '.$text);
    }
}
