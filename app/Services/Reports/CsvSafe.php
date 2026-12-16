<?php

namespace App\Services\Reports;

/**
 * CSV (formula) injection guard: a text cell that a spreadsheet would read as
 * a formula (starts with =, +, -, @, tab or carriage return) gets a leading
 * apostrophe, so Excel / Sheets show it as text. Numbers are written as
 * numbers and never pass through here.
 */
final class CsvSafe
{
    public static function cell(?string $value): string
    {
        $value = (string) $value;

        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
