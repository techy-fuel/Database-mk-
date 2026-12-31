<?php

namespace App\Http\Controllers;

use App\Models\CampaignRecipient;
use App\Support\Messaging\OptOut;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Opened from the link in an email, without signing in. The link is signed, so it works only as we made it. */
class UnsubscribeController extends Controller
{
    /** Opening the link changes nothing: mail scanners open links too. */
    public function show(Request $request, int $recipient): Response
    {
        $recipient = CampaignRecipient::with('campaign.template')->findOrFail($recipient);
        if (! $request->session()->has('locale') && in_array($request->query('lang'), ['en', 'ur'])) {
            app()->setLocale($request->query('lang'));
        }

        return Inertia::render('Unsubscribe', [
            'locale' => app()->getLocale(),
            'purpose' => $recipient->campaign->template->purpose,
            'address' => preg_replace('/(?<=^.).*(?=@)/u', '***', $recipient->address),
            'url' => $request->fullUrl(),
            'done' => $request->session()->get('unsubscribed'),
        ]);
    }

    public function store(Request $request, int $recipient): RedirectResponse
    {
        $recipient = CampaignRecipient::with('campaign.template')->findOrFail($recipient);
        // The button inside a mail program sends no choice: then it covers what the message was.
        $all = $request->has('all') ? $request->boolean('all') : $recipient->campaign->template->purpose === 'institutional';
        $all ? OptOut::everything('email', $recipient->address, 'email-link') : OptOut::withdraw('email', $recipient->address, ['promotional'], 'email-link');

        return redirect($request->fullUrl())->with('unsubscribed', $all ? 'all' : 'promotional');
    }
}
