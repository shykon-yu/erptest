<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Enums\NotificationEnum;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function index()
    {
        $notifications = auth()->user()->notifications()->get();
        return view('admin.notification.index', compact('notifications'));
    }

    public function show($id)
    {
        $notification = auth()->user()->notifications()->findOrFail($id);
        // 标记为已读
//        if($notification){
//            $notification->markAsRead();
//        }


        // 如果是物流报表，直接返回下载地址
        if ($notification->data['type'] === 'logistics') {
            $path = $notification->data['path'] ?? '';

            if ($path) {
                return redirect()->away(url($path));
            }

            return back()->with('error', '文件不存在或已删除');
        }
        $route = NotificationEnum::getRoute($notification->data['type']);
        return Redirect::route($route, $notification->data['id']);
    }

    public function ajaxRead(Request $request)
    {
        $notificationId = $request->notification_id;
        $user = Auth::user();

        $notification = $user->notifications()->findOrFail($notificationId);
        if($notification){
            $notification->markAsRead();
        }

        return response()->json([
            'code' => 200,
            'msg' => '已标记为已读'
        ]);
    }
    // 单个删除
    public function destroy(Request $request)
    {
        $notification = auth()->user()->notifications()->findOrFail($request->id);
        $notification->delete();

        return response()->json([
            'code' => 200,
            'msg' => '删除成功'
        ]);
    }

    // 全部已读
    public function readAll()
    {
        auth()->user()->unreadNotifications->markAsRead();
        return response()->json(['code' => 200, 'msg' => '全部已读']);
    }

    // 批量删除
    public function batchDestroy(Request $request)
    {
        auth()->user()->notifications()->whereIn('id', $request->ids)->delete();
        return response()->json(['code' => 200, 'msg' => '批量删除成功']);
    }

    // 批量已读
    public function batchRead(Request $request)
    {
        auth()->user()
            ->notifications()
            ->whereIn('id', $request->ids)
            ->get()
            ->each
            ->markAsRead();
        return response()->json(['code' => 200, 'msg' => '批量已读成功']);
    }
}
