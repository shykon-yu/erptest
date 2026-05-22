<?php

namespace App\Http\Controllers\Admin\Order;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OutboundRequest;
use App\Jobs\ExportLogisticsExcel;
use App\Models\Outbound;
use App\Services\Admin\CustomerService;
use App\Services\Admin\Order\OutboundService;
use App\Services\Admin\ViewDataService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel;
//use Maatwebsite\Excel\Facades\Excel;
use App\Exports\LogisticsExport;
use Illuminate\Support\Facades\File;

class OutboundController extends Controller
{
    protected $outboundService;
    public function __construct(OutboundService $outboundService)
    {
        $this->middleware('permission:admin.outbounds.index')->only('index','show','logisticsIndex');
        $this->middleware('permission:admin.outbounds.store')->only('create', 'store');
        $this->middleware('permission:admin.outbounds.update')->only('edit', 'update','status','star');
        $this->middleware('permission:admin.outbounds.destroy')->only('destroy','batchDestroy');
        $this->outboundService = $outboundService;

    }

    public function index(Request $request)
    {
        $mainOrders = $this->outboundService->getOutboundsList($request->all());
        return view('admin.order.outbound.index', compact('mainOrders'));
    }

    public function items(Request $request)
    {
        $items = $this->outboundService->getItems($request->all());
        return view('admin.order.outbound.items', compact('items'));
    }

    public function create()
    {
        return view('admin.order.outbound.create');
    }

    public function store(OutboundRequest $request )
    {
        $this->outboundService->store($request->validated());
        return response()->json([
            'code' => 200,
            'msg' => '新增成功',
        ]);
    }
    public function edit(Outbound $outbound)
    {
        $this->authorize('update', $outbound);
        // 预加载子单 + 商品 + SKU + 库存
        $outbound->load([
            'items.goods',
            'items.sku',
        ]);
        $customers = app(CustomerService::class)->getCustomerByDepartmentId($outbound->department_id);
        $warehouses = app(ViewDataService::class)->getWarehouses();
        $warehouses = $warehouses->where('department_id', $outbound->department_id)->values();
        return view('admin.order.outbound.edit', compact('outbound', 'customers', 'warehouses'));
    }

    public function show(Outbound $outbound)
    {
        // 预加载子单 + 商品 + SKU + 库存
        $outbound->load([
            'items.goods',
            'items.sku',
        ]);
        $customers = app(CustomerService::class)->getCustomerByDepartmentId($outbound->department_id);
        $warehouses = app(ViewDataService::class)->getWarehouses();
        $warehouses = $warehouses->where('department_id', $outbound->department_id)->values();
        return view('admin.order.outbound.show', compact('outbound', 'customers', 'warehouses'));
    }

    public function update(OutboundRequest $request, Outbound $outbound)
    {
        $this->outboundService->update($outbound,$request->validated());
        return response()->json([
            'code' => 200,
            'msg' => '修改成功'
        ]);
    }

    public function destroy(Outbound $outbound)
    {
        $this->authorize('delete', $outbound);
        $this->outboundService->destroy($outbound);
        return response()->json([
            'code' => 200,
            'msg' => '删除成功',
        ]);
    }

    //物流订单页面
    public function logisticsIndex(Request $request)
    {
        $mainOrders = $this->outboundService->getOutboundsList($request->all(),true);
        return view('admin.order.outbound.logistics.index', compact('mainOrders'));
    }

    //物流详情页面
    public function logisticsShow(Request $request,$outbound_at,$customer_id,$clearance_id,$payment_id)
    {
        $this->logisticsValidate($customer_id,$clearance_id,$payment_id,$outbound_at);
        $params = [
            'customer_id' => $customer_id,
            'clearance_id' => $clearance_id,
            'payment_id' => $payment_id,
            'outbound_at' => $outbound_at,
        ];
        $items = $this->outboundService->getLogisticsItems($params);
        $fields = ['shipping_mark_text','goods_id'];//传入需要合并的字段
        $indexRowspan = $this->outboundService->getFieldMerge($items, $fields);//获取合并字段坐标
        $jsonParams = json_encode($params);
        return view('admin.order.outbound.logistics.show', compact('items', 'indexRowspan', 'jsonParams'));
    }

    //导出表格
    public function logisticsExcel(Request $request)
    {
        $jsonParams = $request->excel_params??'';
        $params = json_decode($jsonParams);
        $params = [
            'customer_id' => $params->customer_id,
            'clearance_id' => $params->clearance_id,
            'payment_id' => $params->payment_id,
            'outbound_at' => $params->outbound_at,
        ];
        $this->logisticsValidate($params['customer_id'],$params['clearance_id'],$params['payment_id'],$params['outbound_at']);
//        $items = $this->outboundService->getLogisticsItems($params);
//        $fields = ['shipping_mark_text','goods_id'];//传入需要合并的字段
//        $indexRowspan = $this->outboundService->getFieldMerge($items, $fields);//获取合并字段坐标

        ExportLogisticsExcel::dispatch($params, auth()->id());
        return response()->json([
            'code' => 200,
            'msg' => '已提交后台生成，完成后将发送消息通知'
        ]);

        //$excel = app(Excel::class);
//        return $excel->download(
//            new LogisticsExport($items, $indexRowspan),
//            "物流单_".date('YmdHis').".xlsx"
//        );
    }

    public function logisticsValidate( $customer_id, $clearance_id, $payment_id ,$outbound_at )
    {
        $validator = Validator::make([
            'outbound_at'    => $outbound_at,
            'customer_id'    => $customer_id,
            'clearance_id'   => $clearance_id,
            'payment_id'     => $payment_id,
        ], [
            'outbound_at'    => ['required', 'date'],
            'customer_id'    => ['required', 'integer', 'exists:customers,id'],
            'clearance_id'   => ['required', 'integer', 'exists:clearances,id'],
            'payment_id'     => ['required', 'integer', 'exists:payments,id'],
        ]);
        if ($validator->fails()) {
            abort(403, $validator->errors()->first());
        }
    }
}
