<?php

namespace Database\Seeders;

use App\Models\NumberSeries;

/** One series per document type from config/documents.php (firstOrCreate: re-seeding never resets a counter). */
class NumberSeriesModuleSeeder extends ModuleSeeder
{
    public function run(): void
    {
        parent::run();

        foreach (config('documents.types') as $type => $def) {
            NumberSeries::query()->firstOrCreate(['doc_type' => $type], ['prefix' => $def['prefix']]);
        }
    }

    protected function menus(): array
    {
        return [
            ['title' => 'Access', 'sort' => 80, 'children' => [
                ['title' => 'Number series', 'permission' => 'number_series.view', 'path' => '/number-series', 'icon' => 'list', 'sort' => 45],
            ]],
        ];
    }
}
