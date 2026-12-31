<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Campaign;
use App\Models\City;
use App\Models\Course;
use App\Models\Department;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every figure on the dashboard and in the reports. Nothing is stored or estimated: each number is counted
 * when the page opens, with the rules of the people list, and links to exactly the people it counts.
 *
 * A table is ['key', 'title', 'columns' => names, 'rows' => [['label', 'cells' => [['n', 'href']]]]].
 * The screen, the printout and Excel all use the same table.
 */
final class Statistics
{
    /** Category and status in the people list => label */
    private const GROUPS = [
        'current_students' => ['category' => 'student', 'status' => 'active'],
        'alumni' => ['category' => 'graduate'],
        'teachers' => ['category' => 'teacher', 'status' => 'active'],
        'staff' => ['category' => 'staff', 'status' => 'active'],
    ];

    /** @param array{department?: int, branch?: int} $place */
    public function __construct(private readonly AccessScope $scope, private readonly array $place = []) {}

    /** @return list<array> the tables of the people report */
    public function people(): array
    {
        return [$this->summary(), $this->byUnit('department'), $this->byUnit('branch'), $this->students('course'), $this->gender(), $this->cities(), $this->admissions(), $this->graduations()];
    }

    public function count(array $filters = []): int
    {
        return PersonSearch::query($this->scope, [...$this->place, ...$filters])->count();
    }

    public function summary(): array
    {
        $rows = [
            'registered' => [], 'current_students' => self::GROUPS['current_students'], 'suspended' => ['category' => 'student', 'status' => 'suspended'],
            'former' => ['category' => 'former'], 'alumni' => self::GROUPS['alumni'], 'teachers' => self::GROUPS['teachers'], 'staff' => self::GROUPS['staff'],
            'associated' => ['category' => 'associated', 'status' => 'active'],
        ];

        return $this->table('summary', ['people'], array_map(fn ($key, $filters) => $this->row(__("messages.report_$key"), [[$this->count($filters), $filters]]), array_keys($rows), $rows));
    }

    /** Someone who belongs to two departments counts in both, so columns can add up to more than the total. */
    public function byUnit(string $unit): array
    {
        $counts = [];
        foreach (self::GROUPS as $group => $filters) {
            $column = ($filters['category'] === 'student' ? 'e.' : '').$unit.'_id';
            $counts[$group] = $this->grouped($filters, $column);
        }
        $units = $unit === 'department' ? $this->scope->departments(Department::query())->orderBy('sort_order') : $this->scope->branches(Branch::query())->orderByDesc('is_main')->orderBy('sort_order');
        $units = $units->when($this->place[$unit] ?? null, fn ($q, $id) => $q->whereKey($id))->get();
        $used = collect($counts)->flatMap(fn (Collection $c) => $c->keys())->unique();
        $rows = $units->filter(fn ($u) => $u->is_active || $used->contains($u->id))->map(fn ($u) => $this->row(self::name($u),
            array_map(fn ($group, $filters) => [$counts[$group][$u->id] ?? 0, [...$filters, $unit => $u->id]], array_keys(self::GROUPS), self::GROUPS)));
        // Graduates and staff can be recorded without a branch.
        if ($used->contains('')) {
            $rows->push($this->row(__('messages.report_not_recorded'), array_map(fn ($group) => [$counts[$group][''] ?? 0, null], array_keys(self::GROUPS))));
        }

        return $this->table($unit, array_keys(self::GROUPS), $rows);
    }

    public function students(string $by): array
    {
        $counts = $this->grouped(self::GROUPS['current_students'], "e.{$by}_id")->sortDesc();
        $names = Course::whereKey($counts->keys()->filter())->with('department')->get()->keyBy('id');

        return $this->table($by, ['current_students'], $counts->map(fn ($n, $id) => isset($names[$id])
            ? $this->row(self::name($names[$id]).' ('.self::name($names[$id]->department).')', [[$n, [...self::GROUPS['current_students'], $by => $id]]])
            : $this->row(__('messages.report_not_recorded'), [[$n, null]])));
    }

    public function gender(): array
    {
        $counts = $this->list(self::GROUPS['current_students'], 'gender');

        return $this->table('gender', ['current_students'], $counts->map(fn ($n, $gender) => $gender === ''
            ? $this->row(__('messages.report_not_recorded'), [[$n, null]])
            : $this->row(__("messages.export_gender_$gender"), [[$n, [...self::GROUPS['current_students'], 'gender' => $gender]]])));
    }

    public function cities(): array
    {
        $counts = $this->list([], 'city_id');
        $names = City::whereKey($counts->keys()->filter())->get()->keyBy('id');

        return $this->table('city', ['people'], $counts->map(fn ($n, $id) => isset($names[$id])
            ? $this->row(self::name($names[$id]), [[$n, ['city' => $id]]]) : $this->row(__('messages.report_not_recorded'), [[$n, null]])));
    }

    /** Student records by the year of admission, whatever became of them. */
    public function admissions(): array
    {
        return $this->years('admission', 'students', $this->grouped(['category' => 'student'], 's.admission_year'), fn ($year) => ['category' => 'student', 'admission_year' => $year]);
    }

    /** Years recorded only in Hijri are listed as such: one Hijri year touches two Gregorian years. */
    public function graduations(): array
    {
        $table = $this->years('graduation', 'alumni', $this->grouped(self::GROUPS['alumni'], 'graduation_year')->except(['']), $filters = fn ($year) => ['category' => 'graduate', 'graduation_year' => $year]);
        $hijri = $this->records(self::GROUPS['alumni'])->whereNull('graduation_year')->groupBy('hijri_year')->select('hijri_year as k', DB::raw('count(distinct person_id) as n'))
            ->pluck('n', 'k')->sortKeysDesc();
        foreach ($hijri as $year => $n) {
            $table['rows'][] = $this->row(__('messages.report_hijri_only', ['year' => $year]), [[(int) $n, $filters($year)]]);
        }

        return $table;
    }

    /**
     * Campaigns that began in the period. Real and test campaigns are never added together.
     *
     * @return array{live: array, totals: array, mock: array}
     */
    public static function campaigns(?Carbon $from = null, ?Carbon $to = null, ?int $latest = null): array
    {
        $campaigns = Campaign::with('template')->whereNotNull('started_at')->when($from, fn ($q) => $q->where('started_at', '>=', $from->startOfDay()))
            ->when($to, fn ($q) => $q->where('started_at', '<=', $to->endOfDay()))->orderByDesc('started_at')->orderByDesc('id')->when($latest, fn ($q) => $q->limit($latest))->get();
        $counts = DB::table('campaign_recipients')->whereIn('campaign_id', $campaigns->pluck('id'))->groupBy('campaign_id', 'status')
            ->get(['campaign_id', 'status', DB::raw('count(*) as n')])->groupBy('campaign_id')->map(fn ($rows) => $rows->pluck('n', 'status'));
        $figures = function (Campaign $c) use ($counts) {
            $n = fn (string ...$status) => (int) ($counts[$c->id] ?? collect())->only($status)->sum();
            $email = $c->template->channel === 'email';

            // Each step includes the next: what was read was also delivered and sent. Email reports only that it was accepted.
            return $c->driver === 'live'
                ? [$n('sent', 'delivered', 'read'), $email ? null : $n('delivered', 'read'), $email ? null : $n('read'), $n('failed'), $n('unknown'), $n('pending', 'sending'), $n('skipped')]
                : [$n('simulated'), $n('pending', 'sending'), $n('skipped')];
        };
        $row = fn (Campaign $c) => ['label' => $c->name, 'info' => implode(' · ', [__("messages.report_channel_{$c->template->channel}"), __("messages.report_purpose_{$c->template->purpose}")]),
            'on' => $c->started_at->format('Y-m-d'), 'href' => "/messaging/campaigns/$c->id", 'cells' => array_map(fn ($n) => ['n' => $n, 'href' => null], $figures($c))];
        $live = $campaigns->where('driver', 'live');
        $columns = ['sent', 'delivered', 'read', 'failed', 'unclear', 'waiting', 'left_out'];
        $totals = $live->groupBy(fn ($c) => $c->template->channel)->map(function (Collection $group, string $channel) use ($figures, $columns) {
            $rows = $group->map($figures);

            return ['label' => __("messages.report_channel_$channel"), 'cells' => array_map(fn ($i) => ['n' => $rows->every(fn ($r) => $r[$i] === null) ? null : $rows->sum($i), 'href' => null], array_keys($columns))];
        });

        return [
            'totals' => self::table('campaign_totals', $columns, $totals),
            'live' => self::table('campaign_live', $columns, $live->map($row)),
            'mock' => self::table('campaign_mock', ['simulated', 'waiting', 'left_out'], $campaigns->where('driver', '!=', 'live')->map($row)),
        ];
    }

    private function years(string $key, string $column, Collection $counts, callable $filters): array
    {
        $rows = $counts->except([''])->sortKeysDesc()->map(fn ($n, $year) => $this->row((string) $year, [[$n, $filters($year)]]));
        if (isset($counts[''])) {
            $rows->push($this->row(__('messages.report_not_recorded'), [[$counts[''], null]]));
        }

        return [...$this->table($key, [$column], $rows), 'years' => $counts->except([''])->sortKeys()->map(fn ($n, $year) => ['year' => $year, 'n' => $n, 'href' => $this->href($filters($year))])->values()->all()];
    }

    private function records(array $filters)
    {
        return PersonSearch::records($this->scope, $filters['category'], [...$this->place, ...$filters]);
    }

    /** @return Collection<int|string, int> people per value of a record's column; '' when it is empty */
    private function grouped(array $filters, string $column): Collection
    {
        $person = $filters['category'] === 'student' ? 's.person_id' : 'person_id';

        return $this->records($filters)->groupBy($column)->select(DB::raw("$column as k"), DB::raw("count(distinct $person) as n"))->pluck('n', 'k')->map(fn ($n) => (int) $n);
    }

    /** @return Collection<int|string, int> people per value of their own column, most first, empty last */
    private function list(array $filters, string $column): Collection
    {
        $counts = PersonSearch::query($this->scope, [...$this->place, ...$filters])->toBase()->groupBy("people.$column")
            ->select("people.$column as k", DB::raw('count(*) as n'))->pluck('n', 'k')->map(fn ($n) => (int) $n)->sortDesc();
        $empty = $counts->pull('');

        return $empty === null ? $counts : $counts->put('', $empty);
    }

    /** @param list<array{0: int, 1: ?array}> $cells number, and the filters that show the same people */
    private function row(string $label, array $cells): array
    {
        return ['label' => $label, 'cells' => array_map(fn ($c) => ['n' => $c[0], 'href' => $c[0] > 0 && $c[1] !== null ? $this->href($c[1]) : null], $cells)];
    }

    private function href(array $filters): string
    {
        return rtrim('/people?'.http_build_query([...$this->place, ...$filters]), '?');
    }

    private static function table(string $key, array $columns, iterable $rows): array
    {
        return ['key' => $key, 'title' => __("messages.report_title_$key"), 'columns' => array_map(fn ($c) => __("messages.report_$c"), $columns), 'rows' => collect($rows)->values()->all()];
    }

    private static function name(Department|Branch|Course|City $unit): string
    {
        return (string) (app()->getLocale() === 'en' ? ($unit->name_en ?: $unit->name_ur) : ($unit->name_ur ?: $unit->name_en));
    }
}
