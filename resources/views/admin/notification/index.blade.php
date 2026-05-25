@extends('admin.layouts.app')

@section('content')
    <div class="panel panel-default">
        <div class="panel-heading">
            <span class="glyphicon glyphicon-bell"></span>
            <span class="panel-tit">消息通知管理</span>
        </div>

        <div class="panel-body navbar-form">
            <form method="get" action="{{ route('admin.notifications.index') }}" id="search">
                <button type="button" class="btn btn-success btn-sm pull-right m-l-5" id="readAll">
                    <span class="glyphicon glyphicon-ok"></span> 全部已读
                </button>
            </form>

            <table class="table table-bordered table-hover table-striped" id="log_form">
                <thead>
                <tr>
                    <th><input id="all" name="all" type="checkbox" onclick="checkAll()"></th>
                    <th>序号</th>
                    <th>通知标题</th>
                    <th>通知内容</th>
                    <th>通知类型</th>
                    <th>接收人</th>
                    <th>阅读状态</th>
                    <th>通知时间</th>
                    <th>操作</th>
                </tr>
                </thead>
                <tbody id="notification_list">
                @foreach($notifications as $key => $vo)
                    @php
                        $data = is_string($vo->data) ? json_decode($vo->data, true) : $vo->data;
                        $isRead = !is_null($vo->read_at);
                    @endphp
                    <tr class="text-center {{ $isRead ? '' : 'bg-info-light' }}" style="{{ $isRead ? '' : 'background:#fcfdef;' }}">
                        <td><input type="checkbox" name="one[]" value="{{ $vo->id }}"></td>
                        <td>{{ $key+1 }}</td>
                        <td>{{ $data['title'] ?? '系统通知' }}</td>
                        <td style="max-width:280px;white-space: nowrap;overflow: hidden;text-overflow: ellipsis;">
                            {{ $data['content'] ?? '-' }}
                        </td>
                        <td>
                            {{ \App\Enums\NotificationEnum::getText($data['type']) }}
                        </td>
                        <td>{{ $vo->notifiable->name ?? '管理员' }}</td>
                        <td class="change-read" style="cursor: pointer;" data-id="{{ $vo->id }}" data-read="{{ $isRead ? 1 : 0 }}">
                            @if($isRead)
                                <span class="label label-default">已读</span>
                            @else
                                <span class="label label-success">未读</span>
                            @endif
                        </td>
                        <td>{{ $vo->created_at->format('Y-m-d H:i') }}</td>
                        <td>
                            @if($data['type'] === 'logistics' && !empty($data['path']))
                                {{-- 物流单 → 直接下载 --}}
                                <a href="{{ url($data['path']) }}"
                                   class="text-info m-r-1"
                                   target="_blank"
                                   download>
                                    <span class="glyphicon glyphicon-eye-open"></span> 查看
                                </a>
                            @else
                                {{-- 普通通知 → 跳详情页 --}}
                                <a href="{{ url('admin/notifications/show/'.$vo->id) }}"
                                   class="text-info m-r-1">
                                    <span class="glyphicon glyphicon-eye-open"></span> 查看
                                </a>
                            @endif

                            <a href="javascript:;" class="delete del_notification" data-id="{{ $vo->id }}">
                                <span class="glyphicon glyphicon-remove"></span> 删除
                            </a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                <tr>
                    <td colspan="9" class="text-center pagelist">
                    </td>
                </tr>
                <tr>
                    <td colspan="9">
                        <button type="button" class="btn btn-danger btn-sm" onclick="Alldel()">批量删除</button>
                        <button type="button" class="btn btn-success btn-sm m-l-5" onclick="AllRead()">批量已读</button>
                    </td>
                </tr>
                </tfoot>
            </table>
        </div>
    </div>
@endsection

@section('script')
    <script>
        function checkAll() {
            let a = document.getElementById('all');
            let b = document.getElementsByName('one[]');
            for (let i = 0; i < b.length; i++) {
                b[i].checked = a.checked;
            }
        }

        $(function(){
            // 查看通知（标记已读 + 下载/跳转）
            $("#notification_list").on('click', ".view-notification", function () {
                let $this = $(this);
                let id = $this.data("id");
                let type = $this.data("type");
                let path = $this.data("path");
                const baseUrl = "{{ url('/') }}";
                const fullUrl = baseUrl + path;
                $.ajax({
                    url: "{{ route('admin.notifications.ajaxRead') }}",
                    type: "POST",
                    data: {
                        _token: "{{ csrf_token() }}",
                        notification_id: id
                    },
                    dataType: "json",
                    success: function (res) {
                        if (res.code === 200) {
                            let $tr = $this.closest('tr');
                            let $readLabel = $tr.find('.change-read');
                            $readLabel.html('<span class="label label-default">已读</span>');
                            $readLabel.data('read', 1);
                            $tr.css('background', '');

                            if (type === 'logistics' && path) {
                                window.open(fullUrl, '_blank');
                            } else {
                                window.location.href = "{{ url('admin/notifications/show') }}/" + id;
                            }
                        } else {
                            alert(res.msg || '操作失败');
                        }
                    },
                    error: function () {
                        alert('服务器异常');
                    }
                });
            });

            // 单个删除
            $("#notification_list").on('click', ".del_notification", function(){
                if(!confirm("确定要删除这条通知吗？")) return false;
                let id = $(this).data("id");
                let obj = $(this);

                $.ajax({
                    url: "{{ route('admin.notifications.destroy') }}",
                    type: "POST",
                    data: {
                        _token: "{{ csrf_token() }}",
                        _method: "DELETE",
                        id: id
                    },
                    dataType: "json",
                    success: function(data){
                        alert(data.msg);
                        if(data.code === 200){
                            obj.closest("tr").remove();
                        }
                    },
                    error: function(xhr){
                        alert(xhr.responseJSON?.msg || "删除失败");
                    }
                });
            });

            // 点击状态标为已读
            $("#notification_list").on('click', ".change-read", function(){
                let $this = $(this);
                let id = $this.data("id");
                let isRead = $this.data('read');
                if(isRead == 1) return false;

                $.ajax({
                    url: "{{ route('admin.notifications.ajaxRead') }}",
                    type: "POST",
                    data: {
                        _token: "{{ csrf_token() }}",
                        notification_id: id
                    },
                    dataType: "json",
                    success: function (res) {
                        if (res.code === 200) {
                            let $tr = $this.closest('tr');
                            $this.html('<span class="label label-default">已读</span>');
                            $this.data('read', 1);
                            $tr.css('background', '');
                        } else {
                            alert(res.msg || '操作失败');
                        }
                    },
                    error: function () {
                        alert('服务器异常');
                    }
                });
            });

            // 一键已读
            $('#readAll').click(function(){
                if(!confirm("确定要将所有通知标为已读吗？")) return false;
                $.ajax({
                    url: "{{ route('admin.notifications.read.all') }}",
                    type: "POST",
                    data: { _token:"{{ csrf_token() }}" },
                    dataType: "json",
                    success: function(res){
                        alert(res.msg);
                        if(res.code === 200) window.location.reload();
                    }
                })
            });
        });

        // 批量删除
        function Alldel() {
            let ids = [];
            $("input[name='one[]']:checked").each(function(){
                ids.push($(this).val());
            });
            if(ids.length === 0){
                alert("请选择要删除的通知！");
                return false;
            }
            if(!confirm("确定要删除选中通知吗？")) return false;

            $.ajax({
                url: "{{ route('admin.notifications.batch.destroy') }}",
                type: "POST",
                data: {
                    _token: "{{ csrf_token() }}",
                    ids: ids,
                    _method: "DELETE"
                },
                dataType: "json",
                success: function(data){
                    alert(data.msg);
                    if(data.code === 200) window.location.reload();
                },
                error: function(xhr){
                    alert(xhr.responseJSON?.msg || "批量删除失败");
                }
            });
        }

        // 批量已读
        function AllRead() {
            let ids = [];
            $("input[name='one[]']:checked").each(function(){
                ids.push($(this).val());
            });
            if(ids.length === 0){
                alert("请选择要标为已读的通知！");
                return false;
            }

            $.ajax({
                url: "{{ route('admin.notifications.batch.read') }}",
                type: "POST",
                data: {
                    _token: "{{ csrf_token() }}",
                    ids: ids
                },
                dataType: "json",
                success: function(data){
                    alert(data.msg);
                    if(data.code === 200) window.location.reload();
                },
                error: function(xhr){
                    alert(xhr.responseJSON?.msg || "操作失败");
                }
            });
        }
    </script>
@endsection
