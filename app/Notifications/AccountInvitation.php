<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountInvitation extends Notification
{
    public function __construct(private string $link) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('دعوة لتفعيل حسابك في أثر الفريق')
            ->greeting('أهلًا، '.$notifiable->name)
            ->line('حسابك جاهز على منصة أثر الفريق. افتح الرابط وحدّد كلمة مرورك لتفعيل الحساب.')
            ->action('فعّل حسابك', $this->link)
            ->line('إذا انتهت صلاحية الرابط، اطلب رابطًا جديدًا من صفحة تسجيل الدخول.');
    }
}

