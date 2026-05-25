<?php

namespace App\Http\Requests\Api;

use App\Models\Base;
use Illuminate\Foundation\Http\FormRequest;

class UserRequest extends BaseRequest
{
    public function rules() {
        return [
            'username'=>'required|between:2,200|unique:users,username',
            'name' => ['required', 'string',],
            'password'=>'required|between:6,32',
            'verification_key'=>'required|string',
            'verification_code'=>'required|string'
        ];
    }
    public function attributes() {
        return [
            'verification_key'=>'手机短信验证码key',
            'verification_code'=>'手机短信验证码'
        ];
    }
}
