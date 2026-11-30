<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 11:29:09 Asia/Calcutta (UTC+05:30)
*/

namespace App\Exports\QC;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Writes a hardened concrete testing report (HardenedReportService shape) to an .xlsx file.
 */
class HardenedReportExport
{
    public function __construct(private array $report, private array $meta = [])
    {
    }

    public function export(string $filePath): void
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()->setCreator('Modormc ERP')->setTitle($this->report['title']);
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $this->report['title']), 0, 31));

        $sheet->setCellValue('A1', $this->report['title']);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->setCellValue('A2', trim(implode(' · ', array_filter($this->meta))));
        $sheet->getStyle('A2')->getFont()->setItalic(true);

        $headerRow = 4;
        foreach ($this->report['columns'] as $i => [$key, $label]) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($i + 1).$headerRow, $label);
        }
        $last = Coordinate::stringFromColumnIndex(max(1, count($this->report['columns'])));
        $sheet->getStyle("A{$headerRow}:{$last}{$headerRow}")->getFont()->setBold(true);
        $sheet->freezePane('A'.($headerRow + 1));

        $rowNum = $headerRow + 1;
        foreach ($this->report['rows'] as $row) {
            foreach ($this->report['columns'] as $i => [$key, , $type]) {
                $value = $row[$key] ?? null;
                if ($type === 'status' && is_string($value)) {
                    $value = ucfirst(str_replace('_', ' ', $value));
                }
                $cell = Coordinate::stringFromColumnIndex($i + 1).$rowNum;
                // Text cells are written explicitly so codes like "CB-261130-..." are never read as formulas.
                if ($type === 'number' && $value !== null) {
                    $sheet->setCellValue($cell, $value);
                } else {
                    $sheet->setCellValueExplicit($cell, $value === null ? '' : (string) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
            }
            $rowNum++;
        }

        foreach (range(1, count($this->report['columns'])) as $col) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setAutoSize(true);
        }

        (new Xlsx($spreadsheet))->save($filePath);
    }
}
