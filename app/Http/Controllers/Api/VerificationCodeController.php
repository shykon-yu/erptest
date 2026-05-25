<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\VerificationCodeRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Overtrue\EasySms\EasySms;

class VerificationCodeController extends BaseController
{
    public function store(VerificationCodeRequest $request)
    {
        $validated = $request->validated();
        $phoneNumber = $validated['phone_number'];
        $code = str_pad(random_int(1,9999),4,0,STR_PAD_LEFT);

        if( !app()->environment() == 'production' ){
            $code = '8888';
        }else{
            //        try {
//            $easySms->send($phoneNumber, [
//                'template' => config('easysms.gateways.aliyun.templates.register'),
//                'data' => [
//                    'code' => $code
//                ],
//            ]);
//        } catch (\Overtrue\EasySms\Exceptions\NoGatewayAvailableException $exception) {
//            $message = $exception->getException('aliyun')->getMessage();
//            abort(500,$message ?: '');
//        }
        }

        //缓存key
        $key = Str::random(15);
        $cacheKey = 'vc_'.$key;
        $expireAt = now()->addMinutes(3);
        Cache::put($cacheKey,compact('phoneNumber','code'),$expireAt);

        return response()->json([
            'key'=>$key,
            'expireAt'=>$expireAt->toDateTimeString()
        ])->setStatusCode(201);
    }
}
