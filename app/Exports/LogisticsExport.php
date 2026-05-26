<?php

namespace App\Exports;

use App\Exports\Traits\LogisticsFontTrait;
use PhpOffice\PhpSpreadsheet\Settings;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use Maatwebsite\Excel\Events\AfterSheet;


class LogisticsExport extends BaseExport
{
    use LogisticsFontTrait;

    public function __construct($items, $indexRowspan = [])
    {
        parent::__construct($items, $indexRowspan);
    }

    protected $defaultHeight = 120;
    const FORMAT_CURRENCY_KOR	= '_ ₩* #,##0.00_ ;_ ₩* -#,##0.00_ ;_ ₩* "-"??_ ;_ @_ ';

    public function startRow(): int
    {
        return 3;
    }

//    public function collection()
//    {
//        return collect();
//    }

    //标题 表头
    protected function getHeadings(): array
    {
        return [
            // 第一行：标题
            ['物流单', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],

            // 第二行：正常表头
            [
                '唛头','사진','ITEM','LOGO','PRICE','PACKING','CTN','QUANT','AMOUNT',
                'L','W','H','CBM','비고','재질','공정','唛头','担当','毛重','净重','总毛重','总净重'
            ]
        ];
    }

    protected function getMap($item): array
    {
        return [
            $item->shipping_mark_text,
            '',
            $item->goods->name,
            $item->brand_logo,
            $item->price,
            $item->unit_carton_qty,
            $item->carton_qty,
            $item->quantity,
            $item->amount,
            $item->carton_length,
            $item->carton_width,
            $item->carton_height,
            $item->cbm,
            $item->color_text,
            $item->goods->component_kr_text,
            $item->craftMethod->name,
            $item->shipping_mark,
            $item->outbound->department->name,
            $item->gross_weight,
            $item->net_weight,
            bcmul($item->gross_weight, $item->carton_qty, 2),
            bcmul($item->net_weight, $item->carton_qty, 2),
        ];
    }

    public function styles(Worksheet $sheet)
    {
        // 所有单元格默认水平垂直居中
        $sheet->getParent()->getDefaultStyle()->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);

        // 列宽设置
        $columnWidths = [15,30,23,10,13,13,13,13,20,6,6,6,6,25,22,6,6,6,6,6,8,8];
        foreach ($columnWidths as $colIndex => $width) {
            $colLetter = $this->intToColumn($colIndex);
            $sheet->getColumnDimension($colLetter)->setWidth($width);
        }

        // 标题
        $this->getTitleStyle($sheet);
        // 表头
        $this->getHeadingStyle($sheet);
        // 数据行
        $this->getDataStyle($sheet);
        // 合并
        //$this->getMergeStyle($sheet);
        // 合计行
        $this->getTotalStyle($sheet);
        //dump('峰值内存：' . number_format(memory_get_peak_usage() / 1048576, 2) . ' MB');
    }

    // 标题样式
    public function getTitleStyle(Worksheet $sheet){
        // 标题行
        $sheet->setCellValue('A1', '物流单');
        $sheet->mergeCells("A1:N1");
        $sheet->getRowDimension(1)->setRowHeight(30);
        // 标题字体
        $sheet->getStyle('A1')->applyFromArray($this->getTitleFont());
        // 标题边框
        $sheet->getStyle('A1')->applyFromArray($this->getDeafaultBorder());
    }

    // 表头样式
    public function getHeadingStyle(Worksheet $sheet)
    {
        // 表头行
        $sheet->getRowDimension(2)->setRowHeight(30);
        // 表头字体
        $sheet->getStyle("A2:{$this->lastColumnLetter}2")->applyFromArray($this->getHeadingsFont());
        // 表头边框
        $sheet->getStyle("A2:{$this->lastColumnLetter}2")->applyFromArray($this->getDeafaultBorder());
    }

    // 数据样式
    public function getDataStyle(Worksheet $sheet)
    {
        //dump('当前内存：' . number_format(memory_get_usage()/1048576, 2).'MB');
        //带上合计行
        $totalRow = $this->dataEndRow + 1;

        // 全边框,从数据行到合计行
        $sheet->getStyle("A{$this->dataStartRow}:{$this->lastColumnLetter}{$totalRow}")->applyFromArray($this->getDeafaultBorder());

        // 数字相关字体
        $sheet->getStyle("A{$this->dataStartRow}:A{$this->dataEndRow}")->applyFromArray($this->getItemsNumberFont());
        $sheet->getStyle("E{$this->dataStartRow}:H{$this->dataEndRow}")->applyFromArray($this->getItemsNumberFont());
        $sheet->getStyle("J{$this->dataStartRow}:N{$this->dataEndRow}")->applyFromArray($this->getItemsNumberFont());
        $sheet->getStyle("S{$this->dataStartRow}:V{$this->dataEndRow}")->applyFromArray($this->getItemsNumberFont());

        // 金额字段：Gulim 12号 不加粗
        $sheet->getStyle("I{$this->dataStartRow}:I{$totalRow}")->applyFromArray($this->getItemsNumberFont($bold=false));

        // 其他字段默认字体
        $sheet->getStyle("C{$this->dataStartRow}:D{$this->dataEndRow}")->applyFromArray($this->getItemsDefautFont());
        $sheet->getStyle("O{$this->dataStartRow}:T{$this->dataEndRow}")->applyFromArray($this->getItemsDefautFont());

        // 自动换行（비고、재질列）
        $sheet->getStyle("N{$this->dataStartRow}:O{$this->dataEndRow}")->getAlignment()->setWrapText(true);

        // 金额列（E列PRICE、I列AMOUNT）：美元货币格式
        //$sheet->getStyle("N{$this->dataStartRow}:E{$this->dataEndRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_CURRENCY_USD);
        $sheet->getStyle("E{$this->dataStartRow}:E{$this->dataEndRow}")->getNumberFormat()->setFormatCode(self::FORMAT_CURRENCY_KOR);
        $sheet->getStyle("I{$this->dataStartRow}:I{$totalRow}")->getNumberFormat()->setFormatCode(self::FORMAT_CURRENCY_KOR);

        // 数量列（F列PACKING、H列QUANT）：PCS格式
        $sheet->getStyle("F{$this->dataStartRow}:F{$this->dataEndRow}")->getNumberFormat()->setFormatCode('#,##0"PCS"');
        $sheet->getStyle("H{$this->dataStartRow}:H{$totalRow}")->getNumberFormat()->setFormatCode('#,##0"PCS"');


        // 箱数列（G列CTN）：CTNS格式
        $sheet->getStyle("G{$this->dataStartRow}:G{$totalRow}")->getNumberFormat()->setFormatCode('#,##0"CTNS"');

        // 小数点后两位（长宽高方数）
        $sheet->getStyle("J{$this->dataStartRow}:M{$totalRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_00);

        // 小数点后一位（重量相关）
        $sheet->getStyle("S{$this->dataStartRow}:V{$totalRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_0);

        // 循环处理每一行数据
        foreach ($this->items as $index => $item) {
            $currentRow = $this->dataStartRow + $index;


            //处理合并
            if( array_key_exists($index, $this->indexRowspan['shipping_mark_text']) ) {
                $start = $this->dataStartRow + $this->indexRowspan['shipping_mark_text'][$index]['start'];
                $end = $this->dataStartRow + $this->indexRowspan['shipping_mark_text'][$index]['end'];
                $mergeLetters = ['A','G','J','K','L','M','P','Q','R','S','T','U','V'];
                foreach($mergeLetters as $letter) {
                    $sheet->mergeCells("{$letter}{$start}:{$letter}{$end}");
                }

                //商品数量计算，合并首行箱数*当前行单位箱数量
                for($i = $start; $i <= $end; $i ++) {
                    $sheet->setCellValue('H'.$i, "=F{$i}*G{$start}");
                }
            }

            //金额
            $sheet->setCellValue('I'.$currentRow, "=E{$currentRow}*H{$currentRow}");

            //商品相关合并
            if( array_key_exists($index, $this->indexRowspan['goods_id']) ) {
                // 图片插入（사진列，B列）
                if (!empty($item->goods->thumb_image)) {
                    $imagePath = public_path($item->goods->thumb_image);
                    if( file_exists($imagePath) ) {
                        $drawing = new Drawing();
                        $drawing->setPath($imagePath);
                        $drawing->setHeight(110);
                        $drawing->setCoordinates("B{$currentRow}");
                        $drawing->setOffsetX(12);
                        $drawing->setOffsetY(12);
                        $drawing->setWorksheet($sheet);
                        $sheet->getRowDimension($currentRow)->setRowHeight(120); // 图片行高
                        unset($drawing);
                    }
                }
                $start = $this->dataStartRow + $this->indexRowspan['goods_id'][$index]['start'];
                $end = $this->dataStartRow + $this->indexRowspan['goods_id'][$index]['end'];
                $mergeLetters = ['B','C','D','O'];
                foreach($mergeLetters as $letter) {
                    $sheet->mergeCells("{$letter}{$start}:{$letter}{$end}");
                }

                //处理行高
                $averageHeight = intdiv($this->defaultHeight , $this->indexRowspan['goods_id'][$index]['span']);
                $averageHeight = $averageHeight>=25?$averageHeight:25;
                for($i=$start;$i<=$end;$i++) {
                    $sheet->getRowDimension($i)->setRowHeight($averageHeight);
                }
            }
        }
    }

    public function getTotalStyle(Worksheet $sheet)
    {
        $totalRow = $this->dataEndRow + 1;
        $sheet->setCellValue('A'.$totalRow, '합계');
        $sheet->setCellValue('G'.$totalRow, "=SUM(G{$this->dataStartRow}:G{$this->dataEndRow})");
        $sheet->setCellValue('H'.$totalRow, "=SUM(H$this->dataStartRow}:H{$this->dataEndRow})");
        $sheet->setCellValue('I'.$totalRow, "=SUM(I$this->dataStartRow}:I{$this->dataEndRow})");
        $sheet->setCellValue('M'.$totalRow, "=SUM(M$this->dataStartRow}:M{$this->dataEndRow})");
        $sheet->setCellValue('U'.$totalRow, "=SUM(U$this->dataStartRow}:U{$this->dataEndRow})");
        $sheet->setCellValue('V'.$totalRow, "=SUM(V$this->dataStartRow}:V{$this->dataEndRow})");

        // 合计行样式
        $sheet->getRowDimension($totalRow)->setRowHeight(25);
        $sheet->getStyle("A{$totalRow}:{$this->lastColumnLetter}{$totalRow}")->applyFromArray($this->getTotalFont());
    }
}
