<?php
namespace App\Exports\Traits;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Border;

trait LogisticsFontTrait{
    /**
     * 默认边框
     */
    public function getDeafaultBorder(): array
    {
        return [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => $this->defaultBorder,
                ],
            ],
        ];
    }

    /**
     * 标题字体样式
     */
    public function getTitleFont(): array
    {
        return [
            // 字体配置
            'font' => [
                'bold' => true,                // 加粗
                'size' => 22,                   // 字号 22
                'name' => 'Malgun Gothic Semilight'  // 韩文专用字体
            ],
            // 对齐方式
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,  // 水平居中
                'vertical' => Alignment::VERTICAL_CENTER        // 垂直居中
            ]
        ];
    }

    /**
     * 表头样式 表头字体：Gulim 12号 加粗，背景色#99CCFF
     */
    public function getHeadingsFont(): array
    {
        return [
            'font' => [
                'bold' => true,
                'size' => 12,
                'name' => 'Gulim'
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '99CCFF']
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER
            ]
        ];
    }

    /**
     * 数据行默认字体
     * @return array[]
     */
    public function getItemsDefautFont(): array
    {
        return [
            'font' => [
                'bold' => true,
                'size' => 12,
                'name' => 'Malgun Gothic Semilight'
            ]
        ];
    }
    /**
     * @param $bold : true 加粗 false 不加粗
     * @return array[]
     */
    public function getItemsNumberFont($bold = true): array
    {
        return [
            'font' => [
                'bold' => $bold,
                'size' => 12,
                'name' => 'Gulim'
            ]
        ];
    }


    public function getTotalFont(): array
    {
        return [
            'font' => [
                'bold' => true,
                'size' => 12,
                'name' => 'Gulim'
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'FFCC99']
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER
            ]
        ];
    }
}
