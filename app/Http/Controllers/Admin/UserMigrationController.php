<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Goods;
use App\Models\GoodsSkuStock;
use App\Models\OrderItem;
use App\Models\Outbound;
use App\Models\OutboundItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use App\Models\Sku;
use App\Models\Order;
use App\Models\OrderExcel;

class UserMigrationController extends Controller
{
    protected $chunkSize = 20;// 每次插200条，避免数据包太大
    //将老users数据表修改成新表样式集合，存入users表里
    public function migrate()
    {
        $this->updateImage();
    }

    public function updateImage()
    {
        try{
            $goods = Goods::all();
            DB::beginTransaction();
            foreach ($goods as $good) {
                if(!$good->thumb_image){continue;}
                $good->thumb_image = lcfirst($good->thumb_image);
                $good->main_image = lcfirst($good->main_image);
                $good->save();
            }
            DB::commit();
        }catch(\Exception $e){
            DB::rollBack();
        }
    }

    public function fillShipping()
    {
        try{
            DB::beginTransaction();
            $customerBrandMap = OutboundItem::where('carton_length',0)->get();
                //->update(['shipping_mark' => 'DM']);
                //->get();
            //dd($customerBrandMap);
            foreach ($customerBrandMap as $customerBrand){
                $data = OutboundItem::query()
                    ->where('outbound_id',$customerBrand->outbound_id)
                    ->where('outbound_items.carton_no_start',$customerBrand->carton_no_start)
                    ->where('carton_length','>',0)
                    ->get()->first();
                if( !$data ){
                 continue;
                }
                $customerBrand->update([
                    'carton_length'=>$data->carton_length,
                    'carton_width'=>$data->carton_width,
                    'carton_height'=>$data->carton_height,
                    'cbm'=>$data->cbm,
                    'gross_weight'=>$data->gross_weight,
                    'net_weight'=>$data->net_weight,
                ]);
            }
//            foreach ($customerBrandMap as $customerId => $brandLogo) {
//                OutboundItem::whereNull('brand_logo')
//                    ->whereHas('outbound', fn($q) => $q->where('customer_id', $customerId))
//                    ->update(['brand_logo' => $brandLogo]);
//            }
            DB::commit();
        }catch (\Exception $exception){
            DB::rollBack();
            dd($exception);
        }
    }
    public function fillOutboundFiled()
    {
        try{
            DB::beginTransaction();
            $customerBrandMap = OutboundItem::whereNull('brand_logo')
                ->select('outbound_id')
                ->distinct()
                ->with(['outbound:id,customer_id', 'outbound.customer:id,brand_logo'])
                ->get()
                ->pluck('outbound.customer')
                ->filter()
                ->mapWithKeys(fn($c) => [$c->id => $c->brand_logo]);

            foreach ($customerBrandMap as $customerId => $brandLogo) {
                OutboundItem::whereNull('brand_logo')
                    ->whereHas('outbound', fn($q) => $q->where('customer_id', $customerId))
                    ->update(['brand_logo' => $brandLogo]);
            }
            DB::commit();
        }catch (\Exception $exception){
            DB::rollBack();
            dd($exception);
        }
    }
    public function fillFiled()
    {
        try {
            DB::beginTransaction();

            // 分块查询：解决大数据量内存溢出
            GoodsSkuStock::query()->chunk(500, function ($stocks) {
                foreach ($stocks as $item) {
                    // 提前加载关联，避免N+1查询
                    $sku = $item->sku; // 你的SKU模型
                    if ($sku) {
                        $goods = $sku->goods; // 商品模型
                        if ($goods) {
                            $item->update([
                                'department_id' => $goods->department_id,
                                'customer_id'   => $goods->customer_id,
                            ]);
                        }
                    }
                }
            });

            DB::commit();
            echo '填充完成！';
        } catch (\Exception $exception) {
            DB::rollBack();
            dd('错误：' . $exception->getMessage());
        }
    }

    public function migrateOutbound()
    {
        $chunkSize = 50;

        // 只拿订单号
        $orderNumbers = DB::table('dk_outbound')
            ->select('outbound_order_number')
            ->distinct()
            ->pluck('outbound_order_number'); // Collection

        foreach ($orderNumbers->chunk($chunkSize) as $chunkOrderNos) {

            DB::beginTransaction();
            try {
                $allItems = DB::table('dk_outbound')
                    ->whereIn('outbound_order_number', $chunkOrderNos)
                    ->get();

                $grouped = $allItems->groupBy('outbound_order_number');
                foreach ($grouped as $orderNo => $items) {
                    // 防重复
                    $exists = DB::table('outbounds')->where('outbound_code', $orderNo)->exists();
                    if ($exists) {
                        continue;
                    }

                    // ===================== 1. 插入主表 orders =====================
                    $first = $items[0]; // 取第一条当主单信息

                    $mainData = [
                        'department_id' => $first->department_id,
                        'customer_id'   => $first->custom_id,
                        'clearance_id'   => $first->clearance_type_id,
                        'payment_id'   => $first->logistics_paytype_id,
                        'outbound_code'    => $orderNo,
                        'tape'          =>$first->tape,
                        'status'        => $first->status, // 刚下单
                        'seal_container_no'     =>$items->where('container_door_sealing',1)->pluck('carton_number_start')->implode(',')??'',
                        'outbound_at'    => $first->outbound_date ?? now(),
                        'created_user_id' =>$first->user_id,
                        'updated_user_id' =>$first->user_id,
                        'created_at'    => $first->add_time_date ?? null,
                        'updated_at'    => $first->update_time_date ?? null,
                        'deleted_at'    => $first->delete_time_date ?? null,
                    ];

                    $orderId = DB::table('outbounds')->insertGetId($mainData);

                    // ===================== 2. 插入子单 order_items =====================
                    $insertItems = [];
                    foreach ($items as $item) {
                        $insertItems[] = [
                            'outbound_id'          => $orderId,
                            'goods_id'          => $item->products_id,
                            'brand_logo'        => $item->brand_logo,
                            'warehouse_id'      => $item->warehouse_id,
                            'shipping_mark'     => $item->shipping_mark,
                            'carton_no_start'   => $item->carton_number_start,
                            'carton_no_end'     => $item->carton_number_end,
                            'carton_qty'        => $item->box_number,
                            'unit_carton_qty'  => $item->single_box_number,
                            'sku_id'            => $item->products_color_id,
                            'quantity'            => $item->outbound_number,
                            'currency_id'       => $item->currency_id,
                            'price'             => $item->price,
                            'amount'             => bcmul($item->price, $item->outbound_number,2),
                            'carton_length'      => $item->box_data_length,
                            'carton_width'      => $item->box_data_width,
                            'carton_height'     => $item->box_data_height,
                            'cbm'               => $item->cbm,
                            'craft_method_id'   => $item->products_processes_id,
                            'gross_weight'      => $item->gross_weight,
                            'net_weight'        => $item->net_weight,
                            'remark'             => $item->remark,
                            'status'            => $item->status,
                            'created_at'        => $item->add_time_date,
                            'updated_at'        => $item->update_time_date ?? null,
                            'deleted_at'        => $item->delete_time_date ?? null,
                        ];
                    }
                    DB::table('outbound_items')->insert($insertItems);
                }
                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        }
    }

    public function migrateInbound()
    {
        $chunkSize = 50;

        // 只拿订单号
        $orderNumbers = DB::table('dk_inbound')
            ->select('inbound_order_number')
            ->distinct()
            ->pluck('inbound_order_number'); // Collection

        foreach ($orderNumbers->chunk($chunkSize) as $chunkOrderNos) {

            DB::beginTransaction();
            try {
                $allItems = DB::table('dk_inbound')
                    ->whereIn('inbound_order_number', $chunkOrderNos)
                    ->get();

                $grouped = $allItems->groupBy('inbound_order_number');
                foreach ($grouped as $orderNo => $items) {
                    // 防重复
                    $exists = DB::table('inbounds')->where('inbound_code', $orderNo)->exists();
                    if ($exists) {
                        continue;
                    }

                    // ===================== 1. 插入主表 orders =====================
                    $first = $items[0]; // 取第一条当主单信息

                    $mainData = [
                        'department_id' => $first->department_id,
                        'customer_id'   => $first->custom_id,
                        'supplier_id'   => $first->supplier_company_id,
                        'warehouse_id'   => $first->warehouse_id,
                        'inbound_code'    => $orderNo,
                        'status'        => $first->status, // 刚下单
                        'inbound_at'    => $first->inbound_date ?? now(),
                        'created_user_id' =>$first->user_id,
                        'updated_user_id' =>$first->user_id,
                        'created_at'    => $first->add_time_date ?? null,
                        'updated_at'    => $first->update_time_date ?? null,
                        'deleted_at'    => $first->delete_time_date ?? null,
                    ];

                    $orderId = DB::table('inbounds')->insertGetId($mainData);

                    // ===================== 2. 插入子单 order_items =====================
                    $insertItems = [];
                    foreach ($items as $item) {
                        $orderData = OrderItem::query()
                            ->wherehas('order', function ($query) use ($item) {
                                $query->where('order_code', $item->order_number);
                            })
                            ->where('sku_id', $first->products_color_id)
                            ->first();
                        //if(!$orderData){continue;}
                        $insertItems[] = [
                            'inbound_id'          => $orderId,
                            'order_item_id'          => $orderData?$orderData->id:0,
                            'goods_id'          => $item->products_id,
                            'sku_id'            => $item->products_color_id,
                            'quantity'            => $item->inbound_number,
                            'unit_id'           => $item->unit_id ?? 1,
                            'currency_id'       => $item->currency_id,
                            'price'             => $item->price,
                            'amount'             => bcmul($item->price, $item->inbound_number,2),
                            'status'            => $item->status,
                            'created_at'        => $item->add_time_date,
                            'updated_at'        => $item->update_time_date ?? null,
                            'deleted_at'        => $item->delete_time_date ?? null,
                        ];
                    }
                    DB::table('inbound_items')->insert($insertItems);
                }

                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        }
    }

    public function migrateExcel(){
        $oldData = DB::table('dk_excel')
            ->whereNotNull('order_number')
            ->whereNot('order_number','')
            ->get();
        foreach( $oldData as $item ){
            $orderData = Order::query()->where('order_code', $item->order_number)->first();
            if( !$orderData ){
                continue;
            }
            DB::beginTransaction();
            try{
                $data = [
                    'order_id' => $orderData->id,
                    'name' => $item->excel_name,
                    'file_path' => $item->excel_url,
                    'created_at' => $item->add_time_date,
                    'updated_at' => $item->update_time_date,
                ];
//                dd($data);
                $orderExcel = OrderExcel::create( $data );
                $orderData->excel_id = $orderExcel->id;
                $orderData->save();
                DB::commit();
            }catch (\Exception $e){
                DB::rollBack();
            }
        }
    }
    public function updateStatus(){
        DB::table("order_items")
            ->where('status', 1)
            ->update(['status' => 2]);
    }
    public function migrateOrder()
    {
        $chunkSize = 50;

        // 只拿订单号
        $orderNumbers = DB::table('dk_inbound')
            ->select('order_number')
            ->distinct()
            ->pluck('order_number'); // Collection

        foreach ($orderNumbers->chunk($chunkSize) as $chunkOrderNos) {

            DB::beginTransaction();
            try {
                $allItems = DB::table('dk_order')
                    ->whereIn('order_number', $chunkOrderNos)
                    ->get();

                $grouped = $allItems->groupBy('order_number');
                foreach ($grouped as $orderNo => $items) {
                    // 防重复
                    $exists = DB::table('orders')->where('order_code', $orderNo)->exists();
                    if ($exists) {
                        continue;
                    }

                    // ===================== 1. 插入主表 orders =====================
                    $first = $items[0]; // 取第一条当主单信息

                    $mainData = [
                        'department_id' => $first->department_id,
                        'customer_id'   => $first->custom_id,
                        'supplier_id'   => $first->supplier_company_id,
                        'order_code'    => $orderNo,
                        'status'        => $first->order_status, // 刚下单
                        'ordered_at'    => $first->order_date ?? null,
                        'delivery_at'   => $first->delivery_date ?? null,
                        'remark'        => $first->remark ?? null,
                        'is_star'       => $first->star_marks,
                        'created_user_id' =>$first->user_id,
                        'updated_user_id' =>$first->user_id,
                        'created_at'    => $first->add_time_date ?? null,
                        'updated_at'    => $first->update_time_date ?? null,
                        'deleted_at'    => $first->delete_time_date ?? null,
                    ];
                    //dd($mainData);
                    $orderId = DB::table('orders')->insertGetId($mainData);

                    // ===================== 2. 插入子单 order_items =====================
                    $insertItems = [];
                    foreach ($items as $item) {
                        $insertItems[] = [
                            'order_id'          => $orderId,
                            'goods_id'          => $item->products_id,
                            'sku_id'            => $item->products_color_id,
                            'color_card'        => $item->color_card ?? null,
                            'number'            => $item->number,
                            'received_quantity' => $item->inbound_number,
                            'unit_id'           => $item->unit_id ?? 1,
                            'currency_id'       => $item->currency_id,
                            'price'             => $item->price,
                            'status'            => $item->order_status,
                            'created_at'        => $item->add_time_date,
                            'updated_at'        => $item->update_time_date,
                            'deleted_at'        => $item->delete_time_date ?? null,
                        ];
                    }
                    // 批量插入（超快）
                    DB::table('order_items')->insert($insertItems);
                }

                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        }
    }

    public function migrateComponent2()
    {
        $goods = Goods::query()->whereHas('components', function ($query) {
           $query->where('goods_component_id',12);
        })
            ->with('components')
            ->get()->toArray();
        //dd($goods);
        $data = [];
        foreach( $goods as $good ){
            $data[$good['id']] = [];
            foreach( $good['components'] as $component ){
                if( $component['id'] == 12 ){
                    $component_id = 14;
                }else{
                    $component_id = $component['id'];
                }
                $data[$good['id']][$component_id] = ['percent' => $component['pivot']['percent']];
            }
        }
//        dd($data);
        foreach( $data as $goodsId => $components ){
            $goods = Goods::query()->find($goodsId);
            $goods->components()->sync($components);
        }
    }

    public function migratePer(){
        $oldData = DB::table('permissions')->get();
        $data = [];
        foreach ($oldData as $value) {
            if (str_contains($value->name, 'index')) {
                $array = explode('.', $value->name);
                if( isset($data[$value->id]) ){
                    $mergeData = [
                        'name' => $value->name,
                    ];
                }else{
                    $data[$value->id] = [

                    ];
                }
            }
        }
        dd($oldData);
    }
    public function migrateStock(){
        $oldData = DB::table('dk_inventory')->get();
        $data = [];
        foreach ($oldData as $item){
            $color = DB::table('skus')->where('id',$item->products_color_id)->get();
            if($color->isEmpty()){
               continue;
            }
            $data[]=[
                'goods_id'=>$item->products_id,
                'warehouse_id'=>$item->warehouse_id,
                'sku_id'=>$item->products_color_id,
                'stock'=>$item->number,
                'lock_stock'=>0,
                'available_stock'=>$item->number,
                'created_at'=>now(),
                'updated_at'=>now(),
            ];
        }
        DB::table('goods_sku_stocks')->insert($data);
    }
    public function migrateWarehouse(){
        $oldData = DB::table('dk_warehouse')->get();
        $data = [];
        foreach ($oldData as $item){
            $data[] = [
                'id' => $item->id,
                'department_id' => $item->department_id,
                'name' => $item->warehouse_name,
                'status'=>1,
                'sort'=>0,
                'created_at'=>now(),
                'updated_at'=>now(),
            ];
        }
        DB::table('warehouses')->insert($data);
    }
    public function migrateComponent(){
        $oldData = DB::table('goods')->get();
        $componentArray = [];
        foreach ($oldData as $item){
            $component = DB::table('dk_products_ingredients')->where('id',$item->old_component_id)->first();
            if(!$component){
                continue;
            }
            $cn_arr = preg_split('/\s+/', $component->ingredients_cn_name);
            $total = count($cn_arr);
            for($i = 0; $i < $total; $i=$i+2){
                $component_data = DB::table('goods_components')->where('name',$cn_arr[$i])->first();
                if(!$component_data){
                    continue;
                }
                $componentArray[] = [
                    'goods_id'=>$item->id,
                    'goods_component_id'=>$component_data->id,
                    'percent' => substr($cn_arr[$i+1],0,-1),
                ];
            }
        }
        DB::table('goods_goods_component')->insert($componentArray);
    }
    public function migrateimage(){
        $oldData = DB::table('dk_products_color')->whereNotNull('item_no')->get();
        $data = [];
        foreach ($oldData as $item){
            $isset = DB::table('goods')->where('id',$item->products_id)->first();
            if( is_null($isset) ){
                continue;
            }
            $data[] = [
                'id' => $item->id,
                'size' => 'os',
                'goods_id'=>$item->products_id,
                'color' => $item->color_name,
                'status' => $item->status,
                'created_at' => now(),
                'updated_at' => now(),
                'stock' => 0,
                'sell_price' => $item->sell_price,
                'sell_price2' => $item->sell_price2,
                'cost_price' => $item->purchase_price,
                'cost_price2' => $item->purchase_price2,
                'process_price' => $item->process_price,
                'process_step2_price' => $item->process_price2,
            ];
        }
        foreach ($data as $item) {
            Sku::create($item);
        }
    }
    public function migrateGoods()
    {
        $data = [];
        $oldData = DB::table('dk_products')->get();
        foreach ($oldData as $item) {
            $data[] = [
                'id' => $item->id,
                'department_id' => $item->department_id,
                'customer_id' => $item->custom_id,
                'supplier_id' => $item->supplier_company_id,
                'name' => $item->products_name,
                'customer_sku' => $item->item_no,
                'brand_logo' => $item->brand_logo,
                'category_id' => $item->products_category_id,
                'season_id' => $item->products_season_id,
                'status' => $item->status,
                'is_star' => $item->star_marks,
                'main_image' => $item->products_image_id,
                'remark' => $item->remark,
                'created_at' => $item->add_time_date,
                'updated_at' => $item->update_time_date,
                'created_user_id' => $item->user_id,
            ];
        }
        foreach(array_chunk($data, 30) as $chunk) {
            foreach ($chunk as $item) {
                Goods::create($item);
            }
        }
    }

    public function migrateCustom(){
        $oldData = DB::table("dk_supplier_company")->where('status',1)->get();
        $data = [];
        foreach ($oldData as $item){
            $data[] = [
                'id'=>$item->id,
                'name'=>$item->supplier_company_name,
                'supplier_category_id' =>$item->supplier_type_id,
                'contact' =>$item->contract_person,
                'phone' =>$item->phone,
                'email' =>$item->email,
                'address' =>$item->address,
                'status' =>$item->status,
                'remark' =>$item->remark,
                'created_user_id'=>$item->user_id,
                'created_at'=>now(),
                'updated_at'=>now(),
            ];
        }
        //dd($data);
        DB::table('suppliers')->insert($data);
    }
    public function migrateCategory(){
        $oldData = DB::table('dk_products_ingredients')->get();
        $oldDataArray = [];
        foreach($oldData as $item) {
            $cn_arr = preg_split('/\s+/', $item->ingredients_cn_name);
            $ko_arr = preg_split('/\s+/', $item->ingredients_kor_name);
            $en_arr = preg_split('/\s+/', $item->ingredients_en_name);
            foreach ($cn_arr as $key => $value) {
                if( $key % 2 == 0 ){
                    $new_arr = [
                        'name' => $cn_arr[$key],
                        'name_en' => $en_arr[$key],
                        'name_ko' => $ko_arr[$key],
                        'sort' => 0,
                        'status' => 1,
                    ];
                    if(!in_array($new_arr, $oldDataArray) && !array_search($cn_arr[$key], array_column($oldDataArray, 'name')) ){
                        array_push($oldDataArray, $new_arr);
                    }
                }
            }
        }
        $data = [];
        foreach ($oldDataArray as $key => $value) {
            $data[] = [
                'name' => $value['name'],
                'name_en' => $value['name_en'],
                'name_ko' => $value['name_kr'],
                'sort' => 0,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('goods_components')->insert($data);
    }
    public function migerateCate(){
        $oldData = DB::table('dk_products_type')->where('status', 1)->get();
        $data = [];
        foreach ($oldData as $value) {
            $data[]=[
                'old_id'=>$value->id,
                'name'=>$value->products_type_name,
                'parent_id'=>$value->products_category_id,
                'level' => 2,
                'status'=>1,
                'created_at'=>now(),
                'updated_at'=>now(),
            ];
        }
        //dd($data);
        DB::table('goods_categories')->insert($data);
    }
    public function migrateSeason()
    {
        $oldData = DB::table('dk_products_season')->get();
        $data = [];
        foreach ($oldData as $item) {
            $year = explode('-', $item->year);
            $data[] = [
                'id' => $item->id,
                'name' => $item->products_season_name,
                'year' => $year[0],
                'season' => $item->season,
                'status' => $item->status,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('goods_seasons')->insert($data);
    }
    public function migrateMenu()
    {
        $menuData = DB::table('dk_column')->get();
        //dd($menuData->toArray());
        $insertData = [];
        foreach ($menuData as $menu) {
            $insertData[] = [
                'id' => $menu->id,
                'title' => $menu->column,
                'status' => $menu->status,
                'url' => $menu->url,
                'parent_id' => $menu->pid,
                'index_' => $menu->index_,
                'p_index' => max((int)$menu->p_index, 0),
                'order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        //dd($insertData);
        try{
            DB::beginTransaction();
            foreach (array_chunk($insertData, $this->chunkSize) as $chunk) {
                DB::table('menus')->insert($chunk);
            }
            DB::commit();
            dd('执行完成');
        }catch (\Exception $exception){
            DB::rollBack();
            dd($exception->getMessage());
        }
    }
    //存入中间表数据
    public function insertUserDpt()
    {
        $usersData = User::all();
        $inserData = [];
        foreach ($usersData as $user) {
            $departmentArr = explode(',', $user->departments);

            foreach( $departmentArr as $department_id ){
                $inserData[] = [
                    'user_id' => $user->id,
                    'department_id' => $department_id,
                    'created_at' => now(),
                    'updated_at' => now()
                ];
            }
        }
        try{
            DB::beginTransaction();
            DB::table('user_department')->insert($inserData);
            DB::commit();
        }catch (\Exception $exception){
            DB::rollBack();
            dd($exception->getMessage());
        }
        //dd($inserData);
    }
    public function migrateDkUsersToUsers()
    {
        // 1. 获取所有老数据
        $oldUsers = DB::table('dk_users')->get();
        // 2. 定义空数组，批量收集数据
        $userData = [];

        foreach ($oldUsers as $old) {
            // 组装新表结构
            $userData[] = [
                'username'      => $old->user_name,
                'name'          => $old->name,
                'email'         => $old->email,
                'password'      => $old->password,
                'phone_number'  => $old->phone_number,
                'section_id'    => $old->section_id,
                'role_id'       => $old->group_id ?? 0,
                'status'        => $old->status,
                'open_id'       => $old->open_id,
                'created_at'    => now(),
                'updated_at'    => now(),
            ];
        }

        foreach (array_chunk($userData, $this->chunkSize) as $chunk) {
            User::insert($chunk);
        }

        $total = count($userData);
        return "批量迁移完成！共导入 {$total} 条用户！";
    }

    public function migrateDkDptToDpt()
    {
        $oldDpts = DB::table('dk_department')->get();
        $departmentData = [];
        foreach( $oldDpts as $oldDpt ) {
            if( $oldDpt->status == 1 ) {
                $departmentData[] = [
                    'name' => $oldDpt->department_name,
                    'status' => $oldDpt->status,
                    'old_id' => $oldDpt->id,
                ];
            }
        }
        //dd($departmentData);
        foreach( array_chunk($departmentData, $this->chunkSize) as $chunk ) {
            Department::insert($chunk);
        }
        $total = count( $departmentData );
        return "批量迁移完成！共导入 {$total} 条数据！";
    }

    public function migrateUpdateUsers()
    {
        $oldUsers = DB::table('dk_users')->get();
        $userData = [];

        foreach( $oldUsers as $oldUser ) {
            $userData[$oldUser->user_name] = [
                'old_id' => $oldUser->id,
                'departments' => $oldUser->departments,
            ];
        }

        try {
            DB::beginTransaction();

            foreach ($userData as $username => $value) {
                // ✅ 强制转字符串，过滤NULL，解决MySQL隐式转换报错
                $updateData = array_filter($value);
                $updateData['departments'] = implode(',', explode(',', $value['departments']));
                $user_data = User::where('username', $username)->get()->first();
                //dd($user_data->id);
                User::where('id', $user_data->id)->update($updateData);
            }

            DB::commit();
            //return back()->with('success', '批量更新成功');

        } catch (\Exception $e) {
            DB::rollBack();
            dd($e->getMessage()); // 开发环境调试
            // return back()->with('error', $e->getMessage());
        }
    }
}
