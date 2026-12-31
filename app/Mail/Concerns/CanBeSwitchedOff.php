<?php

namespace App\Mail\Concerns;

use App\Domain\Notices\EmailSwitch;
use App\Domain\Notices\NoticeKind;
use App\Models\User;
use Illuminate\Mail\Mailables\Headers;

/** An email whose kind has a switch in App settings: it says why it came and how to stop it. Needs `$user` and `$kind`. */
trait CanBeSwitchedOff
{
    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.EmailSwitch::oneClick($this->user, $this->kind).'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    /** @return array{sent: string, off: string} */
    private function foot(User $user, string $kind): array
    {
        return [
            'sent' => w('You get this because emails about “{labels}” are on.', ['labels' => w(NoticeKind::LABELS[$kind])]),
            'off' => EmailSwitch::url($user, $kind),
        ];
    }
}
