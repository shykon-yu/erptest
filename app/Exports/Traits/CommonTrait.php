<?php
namespace App\Exports\Traits;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Border;

trait CommonTrait{
    //预定义返回值，减少while循环使用，基本满足日常使用
    protected $columns = [
        'A','B','C','D','E','F','G','H','I','J','K','L','M','N','O','P','Q','R','S','T','U','V','W','X','Y','Z',
        'AA','AB','AC','AD','AE','AF','AG','AH','AI','AJ','AK','AL','AM','AN','AO','AP','AQ','AR','AS','AT','AU','AV','AW','AX','AY','AZ',
    ];
    // 数字转 Excel 列字母 1=A,2=B...27=AA
    public function intToColumn($index)
    {
        // 1. 如果在预定义数组里，直接返回（超快！）
        if ($index >= 0 && $index < count($this->columns)) {
            return $this->columns[$index];
        }
        // 2. 超过预定义的，再用算法计算
        $int = $index + 1;
        $column = '';
        while ($int > 0) {
            $int--;
            $column = chr(65 + $int % 26) . $column;
            $int = (int) ($int / 26);
        }
        return $column;
    }

    // 获取最后一列字母
    public function getLastColumnLetter()
    {
        $cols = $this->getMap($this->items->first());
        return $this->intToColumn(count($cols)-1);
    }
}
