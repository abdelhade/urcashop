<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $store = tenant('name') ?: config('app.name');
        $minutes = (int) config('auth.passwords.users.expire', 60);

        return (new MailMessage)
            ->subject('إعادة تعيين كلمة المرور — '.$store)
            ->greeting('مرحبًا '.$notifiable->name)
            ->line('وصلنا طلب لإعادة تعيين كلمة المرور لحسابك في '.$store.'.')
            ->action('تعيين كلمة مرور جديدة', $this->resetUrl($notifiable))
            ->line("الرابط صالح لمدة {$minutes} دقيقة.")
            ->line('إذا لم تطلب ذلك، تجاهل هذه الرسالة وستبقى كلمة مرورك كما هي.')
            ->salutation('مع التحية، '.$store);
    }

    protected function resetUrl($notifiable): string
    {
        $email = urlencode($notifiable->getEmailForPasswordReset());

        return request()->getSchemeAndHttpHost().'/reset-password/'.$this->token.'?email='.$email;
    }
}
