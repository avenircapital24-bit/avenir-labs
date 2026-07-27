<?php

namespace App\Imports;

use App\Models\MasterStock;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithStartRow;

class MasterStockImport implements ToCollection, WithStartRow
{
    public function collection(Collection $rows)
    {
        $parseFloat = function ($val) {
            if ($val === null || $val === '' || $val === '-') return null;
            $cleaned = str_replace(',', '', (string)$val);
            return is_numeric($cleaned) ? (float)$cleaned : null;
        };

        foreach ($rows as $row) {
            if (!isset($row[5]) || trim($row[5]) === '') {
                continue; // Skip if no stock code
            }

            $code = strtoupper(trim($row[5]));

            MasterStock::updateOrCreate(
                ['code' => $code],
                [
                    'name' => isset($row[6]) ? trim($row[6]) : null,
                    'sector' => isset($row[2]) ? trim($row[2]) : null,
                    'sub_industry_code' => isset($row[3]) ? trim($row[3]) : null,
                    'sub_industry' => isset($row[4]) ? trim($row[4]) : null,
                    'is_sharia' => isset($row[7]) && trim($row[7]) === 'S',
                    'fs_date' => isset($row[8]) ? trim($row[8]) : null,
                    'fiscal_year_end' => isset($row[9]) ? trim($row[9]) : null,
                    'eps' => $parseFloat($row[19] ?? null),
                    'book_value' => $parseFloat($row[20] ?? null),
                    'roe' => $parseFloat($row[25] ?? null),
                ]
            );
        }
    }

    public function startRow(): int
    {
        return 5;
    }
}
