<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UserRequest;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use App\Http\Resources\UserResource;
use Illuminate\Support\Facades\Hash;

class UserController extends BaseController
{
    public function store(UserRequest $request)
    {
        $cacheKey = 'vc_'.$request->verification_key;
        $verifyData = Cache::get($cacheKey);
        if(!$verifyData) abort(403,'验证码已失效');

        //防止通过时间差破译
        if(!hash_equals($verifyData['code'],$request->verification_code)){
            throw new AuthenticationException('验证码错误');
        }
        $user = User::create([
            'username'=>$request->username,
            'name' => $request->name,
            'phone_number'=>$verifyData['phoneNumber'],
            'password'=>Hash::make($request->password),
        ]);

        Cache::forget($cacheKey);
        return new UserResource($user);
    }
}
