<?php
namespace App\Services\Admin\Goods;
use App\Models\GoodsSkuStock;
use App\Models\Scopes\DepartmentScope;
use App\Models\Sku;
use App\Services\Admin\BaseService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use App\Models\Goods;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class GoodsService extends BaseService{
    // 可选：重写上传配置（比如商品图片限制10MB）
    public function __construct()
    {
        $this->modelClass = Goods::class;
        $this->cacheKey = 'goods_all';
    }
    protected array $uploadConfig = [
        'allowed_types' => ['jpg', 'png', 'jpeg'],
        'max_size'      => 10 * 1024 * 1024,
        'base_dir'      => 'uploads/images',
        'quality'       => 85,
        'thumb_width'   => 600, // 商品缩略图宽600px
    ];

    //需要清洗的数据
    private $cleanKeys = [
        'id','sell_currency_id','cost_currency_id',
    'component_id','component_percent',
    'status','color','color_card','stock',
    'sell_price','sell_price2','cost_price','cost_price2',
    'process_price','process_step2_price','category_pid'
    ];

    /**
     * 所有商品
     */
    public function getCacheAll()
    {
        return Cache::remember($this->getFullCacheKey() , $this->cacheTtl , function(){
            return Goods::query()
                ->withoutGlobalScope(DepartmentScope::class)//缓存只存一个数据，所以取消部门限制，在viewData里做限制
                ->select(['goods.id','goods.customer_sku','goods.name',
                    'goods.main_image','goods.thumb_image',
                    'goods.created_at','goods.updated_at'])
                ->leftJoin('goods_seasons as gs', 'gs.id', '=', 'goods.season_id')
                ->where('goods.status', 1)
                ->orderBy('goods.is_star', 'desc')
                ->orderBy('gs.year', 'desc')
                ->orderBy('gs.season', 'desc')
                ->orderBy('goods.status', 'desc')
                ->with(['skus'])
                ->get();
        });
    }

    //获取当季产品，前200，剩下的搜索出来
    public function getCurrentGoodsList()
    {
        $data = $this->modelClass::query()
                ->select(['goods.id','goods.customer_sku','goods.name',
                    'goods.created_at','goods.updated_at'])
            ->leftJoin('goods_seasons as gs', 'gs.id', '=', 'goods.season_id')
            ->where('goods.status',1)
            ->orderBy('goods.is_star', 'desc')
            ->orderBy('gs.is_current', 'desc')
            ->orderBy('gs.year', 'desc')
            ->orderBy('gs.season', 'desc')
            ->limit(200)
            ->get();
        return $data;
    }

    public function getGoodsList($params)
    {
        $data = $this->modelClass::query()
            ->select('goods.*')
            ->leftJoin('goods_seasons as gs', 'gs.id', '=', 'goods.season_id')
            ->when($params['name'] ?? '', function ($q) use ($params) {
                $q->where('goods.name', 'like', '%' . trim($params['name']) . '%');
            })
            ->when($params['customer_sku'] ?? '', function ($q) use ($params) {
                $q->where('goods.customer_sku', 'like', '%' . trim($params['customer_sku']) . '%');
            })
            ->when(!empty($params['department_ids']), function ($q) use ($params) {
                $q->whereIn('goods.department_id', $params['department_ids']);
            })
            ->when(!empty($params['customer_ids']), function ($q) use ($params) {
                $q->whereIn('goods.customer_id', $params['customer_ids']);
            })
            ->when(!empty($params['supplier_ids']), function ($q) use ($params) {
                $q->whereIn('goods.supplier_id', $params['supplier_ids']);
            })
            ->when(!empty($params['category_ids']), function ($q) use ($params) {
                $q->whereIn('goods.category_id', $params['category_ids']);
            })
            ->when(!empty($params['season_ids']), function ($q) use ($params) {
                $q->whereIn('goods.season_id', $params['season_ids']);
            })
            ->when(!empty($params['component_ids']), function ($q) use ($params) {
                $q->whereHas('components', function ($qq) use ($params) {
                   $qq->whereIn('id', $params['component_ids']);
                });
            })
            ->when(!empty($params['status']), function ($q) use ($params) {
                $q->whereIn('goods.status', $params['status']);
            })
            ->when(!empty($params['is_star']), function ($q) use ($params) {
                $q->whereIn('goods.is_star', $params['is_star']);
            })
            //->orderByRaw('gs.year desc, gs.season desc, goods.status desc, goods.sort asc')
            ->orderBy('goods.is_star', 'desc')
            ->orderBy('gs.year', 'desc')
            ->orderBy('gs.season', 'desc')
            ->orderBy('goods.status', 'desc')
            ->with([
                'customer:id,name',
                'department:id,name',
                'supplier:id,name',
                'category:id,name',
                'season:id,name',
                'skus:id,goods_id,color',
                'creator:id,name',
                'updater:id,name',
                'components',
                ])
            ->get();
        return $this->paginateCacheData($data, $params,$this->getPerPage());
    }

    public function store(array $data):bool
    {
        $data = $this->cleakkeys($data);//清洗数据
        [$data,$componentArray,$colorArray] = $this->separateData($data);//分离数据
        try {
            DB::beginTransaction();
            // 保存商品
            $goods = $this->getModelClass()::create($data);

            // 同步成分
            if (!empty($componentArray)) {
                throw new \Exception('至少有一种成分',429);
            }
            $syncData = $this->syncComponentsData($componentArray);
            $goods->components()->sync($syncData);

            // 保存SKU（颜色）
            if (!empty($colorArray)) {
                throw new \Exception('至少有一种颜色',429);
            }
            $this->createColors($colorArray,$goods);

            //清理缓存
            $this->clearCache();
            DB::commit();
            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception('新增失败，'.$e->getMessage(), $e->getCode() ?: 500);
        }
    }

    public function createColors(array $colors , Model $goods)
    {
        foreach( $colors as $color ) {
            unset($color['id']);
            $color['goods_id'] = $goods->id;
            $sku = Sku::create($color);
            //生成库存数据
            $data = [
                'department_id' => $goods->department_id,
                'customer_id' => $goods->customer_id,
                'warehouse_id' => $goods->warehouse_id,
                'sku_id' => $sku->id,
                'stock' => $sku->stock,
                'goods_id' => $goods->id,
            ];
            GoodsSkuStock::create($data);
        }
    }

    public function update(Model $model , array $data):bool
    {
        $data = $this->cleakkeys($data);//清洗数据
        [$data,$componentArray,$colorArray] = $this->separateData($data);//分离数据
        try {
            DB::beginTransaction();

            // 如果图片地址发生变化，记录旧地址以便删除
            $mainImagePath = $model->main_image != $data['main_image'] ? $model->main_image : null;
            $thumbImagePath = $model->thumb_image != $data['thumb_image'] ? $model->thumb_image : null;

            //修改商品数据
            $model->update($data);

            // 同步成分
            if (empty($componentArray)) {
                throw new \Exception('至少有一种成分',429);
            }
            $syncData = $this->syncComponentsData($componentArray);
            $model->components()->sync($syncData);

            //处理颜色
            if( empty($colorArray) ) {
                throw new \Exception('至少有一种颜色',429);
            }
            $updateColors = [];//编辑数据
            $deleteColors = [];//删除数据
            $newColors = [];//新增数据

            // 旧数据：ID => 旧数据（构建哈希映射）
            $oldColors = collect($model->skus)->keyBy('id')->toArray();
            foreach ($colorArray as $color) {
                $id = $color['id'] ?? 0;

                // 存在：编辑
                if ($id && isset($oldColors[$id])) {
                    unset($color['stock']);//不能在商品编辑页面修改库存
                    $updateColors[] = $color;
                    unset($oldColors[$id]); // 删掉已匹配的
                }
                // 不存在：新增
                else {
                    $newColors[] = $color;
                }
            }

            //新增颜色数据
            if( !empty($newColors) ) {
                $this->createColors($newColors,$model);
            }

            //编辑颜色数据
            if( !empty($updateColors) ) {
                foreach( $updateColors as $color ){
                    Sku::where('id',$color['id'])->update($color);
                }
            }

            //删除颜色数据
            if( !empty($oldColors) ) {
                foreach( $oldColors as $color ){
                    $deleteColors[] = $color['id'];
                }
                Sku::destroy($deleteColors);
            }

            $this->clearCache();
            DB::commit();
            if( !is_null($mainImagePath) ){
                $this->unlinkImage($mainImagePath);
                $this->unlinkImage($thumbImagePath);
            }
            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception('修改失败，'.$e->getMessage(), $e->getCode() ?: 500);
        }
    }

    public function destroy(Model $model): bool
    {
        try {
            DB::beginTransaction();
            $model->delete();
            $model->skus()->delete();
            //$model->stocks()->delete();
            $this->clearCache();
            DB::commit();
            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception('删除失败，'.$e->getMessage(), $e->getCode() ?: 500);
        }
    }

    public function batchDestroy(array $ids): bool
    {
        try {
            if(empty($ids)){
                throw new \Exception('请选择', 400);
            }
            foreach( $ids as $id ){
                $goods = $this->getModelClass()::find($id);
                if( $goods ){
                    $this->destroy($goods);
                }
            }
            $this->clearCache();
            return true;
        } catch (\Exception $e) {
            throw new \Exception('批量删除失败，'.$e->getMessage(), $e->getCode() ?: 500);
        }
    }

    //分离数据
    public function separateData(array $data):array
    {
        // 取出成分/颜色并从主数据移除
        $componentArray = $data['components'] ?? [];
        $colorArray     = $data['colors'] ?? [];
        unset($data['components'], $data['colors']);
        return [$data, $componentArray, $colorArray];
    }
    //清洗数据
    public function cleakkeys($data){
        foreach ($this->cleanKeys as $key) {
            if(isset($data[$key])){
                unset($data[$key]);
            }
        }
        return $data;
    }

    //同步成分格式
    public function syncComponentsData(array $data):array
    {
        $syncData = collect($data)->mapWithKeys(function ($item) {
            return [
                $item['component_id'] => ['percent' => $item['percent']]
            ];
        })->all();
        return $syncData;
    }

    // 商品搜索接口
    public function search($params)
    {
        try {
            $goods = Goods::query()
                ->select('goods.id','goods.name','goods.customer_sku')
                ->leftJoin('goods_seasons as gs', 'gs.id', '=', 'goods.season_id')
                ->where('goods.customer_id', $params['customer_id'])
                ->when(!empty($params['keyword']), function ($q) use ($params) {
                    $q->where(function ($query) use ($params) {
                        $query->where('goods.customer_sku', 'like', '%'.$params['keyword'].'%')
                            ->orWhere('goods.name', 'like', '%'.$params['keyword'].'%');
                    });
                })
                ->select(['goods.id', 'goods.customer_sku', 'goods.name'])
                ->orderBy('goods.is_star', 'desc')
                ->orderBy('gs.is_current', 'desc')
                ->orderBy('gs.year', 'desc')
                ->orderBy('gs.season', 'desc')
                ->limit(200)
                ->get();
            return $goods;
        } catch (\Exception $e) {
            throw new \Exception('获取失败，'.$e->getMessage(), $e->getCode() ?: 500);
        }
    }

    public function getGoodsInfo($goodsId)
    {
        try {
            $goods = Goods::query()->find($goodsId);
            return $goods;
        } catch (\Exception $e) {
            throw new \Exception('获取失败，'.$e->getMessage(), $e->getCode() ?: 500);
        }
    }

    public function getCustomerGoodsWithStock(array $params)
    {
        return Goods::whereHas('stocks', function ($query) use ($params) {
            $query->where('customer_id', $params['customer_id'])
                ->where('warehouse_id', $params['warehouse_id'])
                ->where('stock', '>', 0);
        })->get();
    }
}
