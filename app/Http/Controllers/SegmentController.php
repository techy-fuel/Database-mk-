<?php

namespace App\Http\Controllers;

use App\Models\AudienceSegment;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\Event;
use App\Models\User;
use App\Support\AccessScope;
use App\Support\Alumni;
use App\Support\Messaging\Audience;
use App\Support\Permissions;
use App\Support\Placement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Anyone preparing campaigns can describe a group. How many people it holds is shown only after approval. */
class SegmentController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Messaging/Audiences', [
            'segments' => AudienceSegment::with('creator', 'approver')->orderByDesc('is_active')->orderByDesc('id')->paginate(25)->through(fn (AudienceSegment $s) => [
                ...$s->only('id', 'name', 'filters', 'is_active'), 'by' => $s->creator->name, 'approver' => $s->approver?->name,
                'people' => $s->approved_at ? Audience::ofSegment($s)->count() : null,
            ]),
            // Names of departments, courses and so on are not personal, so everyone preparing campaigns may choose from all.
            'options' => [...Placement::options(AccessScope::everything()), 'cities' => City::orderBy('name_en')->get()],
            'countries' => Alumni::countries(),
            'events' => Event::orderByDesc('starts_at')->limit(200)->get(['id', 'title']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $segment = AudienceSegment::create([...$this->validated($request), ...$this->approval($request->user()), 'created_by' => $request->user()->id]);
            AuditLog::record('segment.created', $segment, null, $segment->only('name', 'filters', 'approved_by'));
        });

        return back()->with('success', 'saved');
    }

    public function update(Request $request, int $segment): RedirectResponse
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($request, $segment, $data) {
            $segment = AudienceSegment::lockForUpdate()->findOrFail($segment);
            $old = $segment->only('name', 'filters', 'is_active', 'approved_by');
            ksort($old['filters']);
            ksort($data['filters']);
            // Other people than before: somebody has to approve it again.
            $segment->update([...$data, ...($old['filters'] == $data['filters'] ? [] : $this->approval($request->user()))]);
            AuditLog::record('segment.updated', $segment, $old, $segment->only('name', 'filters', 'is_active', 'approved_by'));
        });

        return back()->with('success', 'saved');
    }

    public function approve(Request $request, int $segment): RedirectResponse
    {
        DB::transaction(function () use ($request, $segment) {
            $segment = AudienceSegment::lockForUpdate()->findOrFail($segment);
            $segment->update($this->approval($request->user()));
            AuditLog::record('segment.approved', $segment, null, $segment->only('name', 'filters'));
        });

        return back()->with('success', 'saved');
    }

    /** The group is limited to people its approver may see, so an approver must be able to see people. */
    private function approval(User $user): array
    {
        $may = $user->can(Permissions::CAMPAIGNS_APPROVE) && $user->can(Permissions::PEOPLE_VIEW);

        return ['approved_by' => $may ? $user->id : null, 'approved_at' => $may ? now() : null];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'is_active' => ['required', 'boolean'],
            'filters' => ['present', 'array'], ...collect(Audience::rules())->mapWithKeys(fn ($rule, $key) => ["filters.$key" => $rule])->all(),
        ]);
        $data['filters'] = array_filter(array_intersect_key($data['filters'] ?? [], Audience::rules()), filled(...));

        return $data;
    }
}
