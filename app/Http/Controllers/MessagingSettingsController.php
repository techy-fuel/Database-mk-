<?php

namespace App\Http\Controllers;

use App\Support\Messaging\Channels;
use App\Support\Messaging\WhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/** Shows whether each channel is ready. Keys are entered in .env on the server only, and never shown here. */
class MessagingSettingsController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('Messaging/Settings', [
            'channels' => array_map(fn ($channel) => [
                'channel' => $channel, 'live' => Channels::live($channel), 'wanted' => config("messaging.$channel.driver") === 'live', 'missing' => Channels::missing($channel),
            ], Channels::ALL),
            'webhook' => route('webhooks.whatsapp'),
            'consentAge' => config('messaging.consent_age'),
            'result' => $request->session()->get('check'),
        ]);
    }

    public function check(Request $request, string $channel): RedirectResponse
    {
        abort_unless(Channels::live($channel), 409);
        if ($channel === 'whatsapp') {
            return back()->with('check', ['channel' => $channel, ...WhatsApp::check()]);
        }
        try {
            Mail::raw(__('messages.test_mail'), fn ($m) => $m->to($request->user()->email)->subject(__('messages.test_mail_subject')));
        } catch (TransportExceptionInterface) {
            return back()->with('check', ['channel' => $channel, 'ok' => false, 'detail' => __('messages.test_mail_failed')]);
        }

        return back()->with('check', ['channel' => $channel, 'ok' => true, 'detail' => __('messages.test_mail_sent', ['email' => $request->user()->email])]);
    }
}
