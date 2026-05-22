<?php

namespace App\Exports;

use App\Exports\Traits\CommonTrait;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStartRow;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Border;

abstract class BaseExport implements FromCollection, WithStyles, WithMapping ,WithStartRow ,WithHeadings
{
    use CommonTrait;
    protected $lastColumnLetter;
    protected $dataStartRow;
    protected $dataEndRow;

    //子类继承时，如果默认边框不一样，直接修改就行
    protected $defaultBorder = Border::BORDER_THIN;

    public function __construct(protected $items,protected $indexRowspan = [])
    {
        $this->dataStartRow = $this->startRow();
        $this->dataEndRow = $this->dataStartRow + $this->items->count() - 1;
        $this->lastColumnLetter = $this->getLastColumnLetter();
    }

    public function collection()
    {
        return $this->items;
    }

    abstract protected function getHeadings(): array;

    final public function headings(): array
    {
        return $this->getHeadings();
    }

    abstract protected function getMap($item): array;

    final public function map($item): array
    {
        return $this->getMap($item);
    }



    // 样式
    public function styles(Worksheet $sheet){}

    // startRow 从第几行开始输出
    abstract public function startRow(): int;
}
