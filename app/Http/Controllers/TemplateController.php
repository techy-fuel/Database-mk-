<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\MessageTemplate;
use App\Support\Messaging\Channels;
use App\Support\Messaging\Text;
use App\Support\Messaging\WhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TemplateController extends Controller
{
    private const FIELDS = ['channel', 'name', 'language', 'purpose', 'subject', 'body'];

    public function index(): Response
    {
        return Inertia::render('Messaging/Templates', [
            'templates' => MessageTemplate::orderByDesc('is_active')->orderByDesc('id')->paginate(25)->through(fn (MessageTemplate $t) => [
                ...$t->only('id', ...self::FIELDS), ...$t->only('is_active', 'provider_status', 'provider_reason', 'provider_category'), 'locked' => $t->locked(),
            ]),
            'placeholders' => [...Text::PERSON, ...Text::EVENT],
            'live' => Channels::live('whatsapp'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        DB::transaction(function () use ($request, $data) {
            $template = MessageTemplate::create([...$data, 'created_by' => $request->user()->id]);
            AuditLog::record('template.created', $template, null, $template->only(self::FIELDS));
        });

        return back()->with('success', 'saved');
    }

    public function update(Request $request, int $template): RedirectResponse
    {
        DB::transaction(function () use ($request, $template) {
            $template = MessageTemplate::lockForUpdate()->findOrFail($template);
            // Once used, the text stays as people received it. It can still be switched off.
            $data = $template->locked() ? $request->validate(['is_active' => ['required', 'boolean']]) : $this->validated($request, $template);
            $old = $template->only([...self::FIELDS, 'is_active']);
            $template->update($data);
            AuditLog::record('template.updated', $template, $old, $template->only([...self::FIELDS, 'is_active']));
        });

        return back()->with('success', 'saved');
    }

    /** Sends it to Meta for approval, or asks Meta for the decision. */
    public function provider(int $template): RedirectResponse
    {
        $template = MessageTemplate::findOrFail($template);
        abort_unless($template->channel === 'whatsapp' && Channels::live('whatsapp'), 409);
        $first = $template->provider_template_id === null;
        $error = $first ? WhatsApp::submit($template) : WhatsApp::refresh($template);
        if ($error) {
            throw ValidationException::withMessages(['template' => __('messages.meta_says', ['error' => $error])]);
        }
        if ($first) {
            AuditLog::record('template.submitted', $template, null, $template->only('name', 'provider_status'));
        }

        return back()->with('success', 'saved');
    }

    private function validated(Request $request, ?MessageTemplate $template): array
    {
        $whatsapp = $request->input('channel') === 'whatsapp';
        $data = $request->validate([
            'channel' => ['required', Rule::in(Channels::ALL)],
            'language' => ['required', Rule::in(['en', 'ur'])],
            'purpose' => ['required', Rule::in(['institutional', 'promotional'])],
            // WhatsApp allows only small letters, digits and underscores in a name.
            'name' => ['required', 'string', 'max:255', ...($whatsapp ? ['regex:/^[a-z0-9_]+$/'] : []),
                Rule::unique('message_templates')->where('channel', $request->input('channel'))->where('language', $request->input('language'))->ignore($template)],
            'subject' => [$whatsapp ? 'prohibited' : 'required', 'nullable', 'string', 'max:200'],
            'body' => ['required', 'string', $whatsapp ? 'max:1024' : 'max:10000'],
            'is_active' => ['required', 'boolean'],
        ], ['name.regex' => __('messages.template_name')]);

        $unknown = array_diff(Text::placeholders(($data['subject'] ?? '').$data['body']), Text::PERSON, Text::EVENT);
        if ($unknown) {
            throw ValidationException::withMessages(['body' => __('messages.unknown_placeholder', ['name' => '{{'.reset($unknown).'}}'])]);
        }
        if ($whatsapp && preg_match('/^\{\{|\}\}$/', trim($data['body']))) {
            throw ValidationException::withMessages(['body' => __('messages.placeholder_edge')]);
        }

        return ['subject' => null, ...$data];
    }
}
