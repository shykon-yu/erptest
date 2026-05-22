<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LogisticsExportNotify extends Notification
{
    use Queueable;
    public function __construct(protected $notification){}

    public function via($notifiable)
    {
        //return ['mail'];
        return ['database'];
    }

    public function toMail($notifiable)
    {
        return (new MailMessage)
                    ->line('The introduction to the notification.')
                    ->action('Notification Action', url('/'))
                    ->line('Thank you for using our application!');
    }

    public function toArray($notifiable)
    {
        return [
            'title'   => '物流单',
            'content' => "报表名称：{$this->notification['file_name']} 已成功生成",
            'path' => $this->notification['file_path'],
            'id'      => 0,
            'type'    => 'logistics',
        ];
    }
}
