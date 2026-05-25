<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\Admin\Order\OutboundService;
use App\Services\Admin\Order\InboundService;
use Illuminate\Support\Facades\Cache;

class InfoController extends Controller
{
    public function info(Request $request)
    {$value = Cache::get('vc_qgVrcTzRg0sE0Ss');
        $subDays = today()->subDays(30);
        $params = [
            'start_date' => $subDays,
        ];
        $inboundsDays = InboundService::instance()->getInboundsInfoList($params);
        $outboundsDays = OutboundService::instance()->getOutboundsInfoList($params);
        $outbounds = OutboundService::instance()->getOutboundsInfoList($request->all());
        return view('admin.dashboard.info', compact('outbounds','inboundsDays', 'outboundsDays'));
    }
}
