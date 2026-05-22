<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\InboundCreateNotify;
use App\Notifications\LogisticsExportNotify;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\File;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\LogisticsExport;
use Illuminate\Support\Facades\Storage;
use App\Services\Admin\Order\OutboundService;
use Illuminate\Support\Facades\Notification;

class ExportLogisticsExcel implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // 直接接收：已经查好的数据 + 已经算好的合并坐标
//    protected $items;
//    protected $indexRowspan;
    protected $userId;

    /**
     * 构造方法只接收数据
     */
    public function __construct(protected $params, $userId)
    {
//        $this->items = $items;
//        $this->indexRowspan = $indexRowspan;
        $this->userId = $userId;
    }

    /**
     * 只做导出
     */
    public function handle()
    {
        ini_set('memory_limit', '2G');
        ini_set('max_execution_time', '300');

        $items = OutboundService::instance()->getLogisticsItems($this->params);
        $fields = ['shipping_mark_text','goods_id'];//传入需要合并的字段
        $indexRowspan = OutboundService::instance()->getFieldMerge($items, $fields);//获取合并字段坐标

        $fileName = "物流单_" . date('YmdHis') . ".xlsx";
        $relativePath = "exports/" . $fileName;
        $absolutePath = public_path($relativePath);

        // 创建目录
        if (!File::exists(public_path('exports'))) {
            File::makeDirectory(public_path('exports'), 0755, true, true);
        }

        $content = app('excel')->raw(
            new LogisticsExport($items, $indexRowspan),
            \Maatwebsite\Excel\Excel::XLSX  // 这里只需要格式！
        );
        File::put($absolutePath, $content);

        $notification = [
            'file_name' => $fileName,
            'file_path' => $relativePath,
        ];
        $user = User::find($this->userId);
        if ($user) {
            Notification::send($user, new LogisticsExportNotify($notification));
        }

        \Log::info(" Excel文件生成成功！");
        \Log::info(" 文件名：{$fileName}");
        \Log::info(" 完整路径：$relativePath");
        \Log::info(" 访问地址：/exports/{$fileName}");
    }

    public function failed(\Throwable $exception)
    {
        \Log::error('物流导出失败：' . $exception->getMessage());
    }
}
