<?php

namespace App\Notifications;

use App\Models\SiteBuild;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/** Tells the owner that a rebuild failed and the previous version is still live. */
class SiteBuildFailed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SiteBuild $build) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('The website rebuild failed')
            ->line('The latest changes were NOT published. The previous version of the website is still live.')
            ->line('Reason (shortened):')
            ->line(new HtmlString('<pre style="white-space: pre-wrap; font-family: inherit;">'.e((string) $this->build->error_excerpt).'</pre>'))
            ->action('Open site publishing', url('/admin/site-builds'));
    }
}
