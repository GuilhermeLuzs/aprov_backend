<?php

namespace App\Services;

use App\Enums\ReactionType;
use App\Models\Badge;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerBadge;
use App\Models\PointTransaction;
use App\Models\Review;
use App\Support\PublicFileUrl;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BadgeAwarder
{
    public function __construct(private readonly RewardLedger $ledger) {}

    public function sync(int $customerId, bool $revoke = false): array
    {
        return DB::transaction(function () use ($customerId, $revoke) {
            Customer::query()->lockForUpdate()->findOrFail($customerId);

            $countsByCompany = $this->countsByCompany($customerId);
            $platformCounts = $this->platformCounts($countsByCompany);
            $badges = Badge::query()->orderBy('position')->get();
            $held = CustomerBadge::query()->held()->where('customer_id', $customerId)->get();
            $earned = [];

            foreach ($badges as $badge) {
                $scopes = $badge->scope === Badge::SCOPE_PLATFORM
                    ? [0 => $platformCounts]
                    : $countsByCompany;

                foreach ($scopes as $companyId => $counts) {
                    $companyId = $companyId ?: null;
                    $reached = ($counts[$badge->criteria] ?? 0) >= $badge->threshold;
                    $owned = $held->first(fn (CustomerBadge $row) => $row->badge_id === $badge->id && $row->company_id === $companyId);

                    if ($reached && ! $owned) {
                        $row = $this->award($customerId, $badge, $companyId);
                        $earned[] = $this->view($badge, $counts, $row, $companyId ? Company::query()->with('coin')->find($companyId) : null);
                    }
                }
            }

            if (! $revoke) {
                return $earned;
            }

            $held->each(function (CustomerBadge $row) use ($badges, $countsByCompany, $platformCounts) {
                $badge = $badges->firstWhere('id', $row->badge_id);
                $counts = $row->company_id === null ? $platformCounts : ($countsByCompany[$row->company_id] ?? []);

                if ($badge && ($counts[$badge->criteria] ?? 0) < $badge->threshold) {
                    $this->revoke($row, $badge);
                }
            });

            return $earned;
        });
    }

    public function collection(Customer $customer, bool $withNext = true): array
    {
        $countsByCompany = $this->countsByCompany($customer->id);
        $platformCounts = $this->platformCounts($countsByCompany);
        $badges = Badge::query()->orderBy('position')->get();
        $held = CustomerBadge::query()->held()->where('customer_id', $customer->id)->get();
        $companyIds = collect(array_keys($countsByCompany))->merge($held->pluck('company_id')->filter())->unique();
        $companies = Company::query()->with('coin')->whereIn('id', $companyIds)->get();
        $ownedRow = fn (Badge $badge, ?int $companyId) => $held->first(fn (CustomerBadge $row) => $row->badge_id === $badge->id && $row->company_id === $companyId);

        $platform = $badges->where('scope', Badge::SCOPE_PLATFORM)
            ->groupBy('group')
            ->flatMap(fn (Collection $group) => $this->earnedAndNext(
                $group->map(fn (Badge $badge) => $this->view($badge, $platformCounts, $ownedRow($badge, null), null)),
                $withNext,
            ))
            ->values();

        $byCompany = $companies->map(function (Company $company) use ($badges, $countsByCompany, $ownedRow, $withNext) {
            $counts = $countsByCompany[$company->id] ?? [];
            $views = $badges->where('scope', Badge::SCOPE_COMPANY)
                ->groupBy('group')
                ->flatMap(fn (Collection $group) => $this->earnedAndNext(
                    $group->map(fn (Badge $badge) => $this->view($badge, $counts, $ownedRow($badge, $company->id), $company)),
                    $withNext,
                ))
                ->values();

            return [
                'company' => $this->company($company),
                'earnedCount' => $views->where('earned', true)->count(),
                'badges' => $views,
            ];
        })
            ->filter(fn (array $entry) => $entry['badges']->isNotEmpty())
            ->sortBy([['earnedCount', 'desc'], ['company.name', 'asc']])
            ->values();

        return [
            'featured' => $this->featured($customer->id),
            'platform' => $platform,
            'companies' => $byCompany,
        ];
    }

    public function featured(int $customerId): Collection
    {
        return CustomerBadge::query()
            ->held()
            ->with(['badge', 'company.coin'])
            ->where('customer_id', $customerId)
            ->where('is_featured', true)
            ->orderBy('earned_at')
            ->limit(CustomerBadge::MAX_FEATURED)
            ->get()
            ->map(fn (CustomerBadge $row) => $this->view($row->badge, [$row->badge->criteria => $row->badge->threshold], $row, $row->company))
            ->values();
    }

    private function award(int $customerId, Badge $badge, ?int $companyId): CustomerBadge
    {
        $row = CustomerBadge::create([
            'customer_id' => $customerId,
            'badge_id' => $badge->id,
            'company_id' => $companyId,
            'earned_at' => now(),
        ]);

        $this->ledger->creditPoints($customerId, $badge->points_reward, $badge->xp_reward);

        if ($badge->points_reward > 0) {
            PointTransaction::create([
                'customer_id' => $customerId,
                'type' => PointTransaction::BADGE,
                'amount' => $badge->points_reward,
                'customer_badge_id' => $row->id,
            ]);
        }

        return $row;
    }

    private function revoke(CustomerBadge $row, Badge $badge): void
    {
        $row->update(['revoked_at' => now(), 'is_featured' => false]);

        $this->ledger->debitPoints($row->customer_id, $badge->points_reward, $badge->xp_reward);

        if ($badge->points_reward > 0) {
            PointTransaction::create([
                'customer_id' => $row->customer_id,
                'type' => PointTransaction::REVERSED,
                'amount' => $badge->points_reward,
                'customer_badge_id' => $row->id,
            ]);
        }
    }

    private function view(Badge $badge, array $counts, ?CustomerBadge $owned, ?Company $company): array
    {
        return [
            'id' => $owned ? (string) $owned->id : null,
            'slug' => $badge->slug,
            'group' => $badge->group,
            'tier' => $badge->tier,
            'name' => $badge->name,
            'goal' => $badge->description,
            'threshold' => $badge->threshold,
            'progress' => min($counts[$badge->criteria] ?? 0, $badge->threshold),
            'points' => $badge->points_reward,
            'xp' => $badge->xp_reward,
            'earned' => $owned !== null,
            'earnedAt' => $owned?->earned_at?->toIso8601String(),
            'featured' => (bool) $owned?->is_featured,
            'company' => $company ? $this->company($company) : null,
        ];
    }

    private function earnedAndNext(Collection $views, bool $withNext): Collection
    {
        $kept = $views->filter(fn (array $view) => $view['earned']);
        $next = $withNext ? $views->first(fn (array $view) => ! $view['earned']) : null;

        return $next ? $kept->push($next) : $kept;
    }

    private function company(Company $company): array
    {
        return [
            'id' => (string) $company->id,
            'name' => $company->name,
            'logoUrl' => PublicFileUrl::of($company->logo_url),
            'coinColor' => $company->coin?->color,
            'coinIcon' => $company->coin?->icon,
        ];
    }

    private function platformCounts(array $countsByCompany): array
    {
        $total = [Badge::CRITERIA_COMPANIES => 0];
        foreach ($countsByCompany as $counts) {
            if (($counts[Badge::CRITERIA_REVIEWS] ?? 0) > 0) {
                $total[Badge::CRITERIA_COMPANIES]++;
            }
            foreach ($counts as $criteria => $count) {
                $total[$criteria] = ($total[$criteria] ?? 0) + $count;
            }
        }

        return $total;
    }

    private function countsByCompany(int $customerId): array
    {
        $reviews = fn () => Review::query()
            ->published()
            ->withAuthor()
            ->where('reviews.customer_id', $customerId)
            ->join('items', 'items.id', '=', 'reviews.item_id')
            ->groupBy('items.company_id');

        $criteria = [
            Badge::CRITERIA_REVIEWS => $reviews()
                ->selectRaw('items.company_id, COUNT(DISTINCT reviews.item_id) as total'),
            Badge::CRITERIA_MEDIA => $reviews()
                ->whereExists(fn ($media) => $media->from('review_media')->whereColumn('review_media.review_id', 'reviews.id')->whereNull('review_media.removed_at'))
                ->selectRaw('items.company_id, COUNT(DISTINCT reviews.item_id) as total'),
            Badge::CRITERIA_AGREEMENTS => $reviews()
                ->join('review_reactions', 'review_reactions.review_id', '=', 'reviews.id')
                ->where('review_reactions.type', ReactionType::Agree)
                ->selectRaw('items.company_id, COUNT(*) as total'),
        ];

        $counts = [];
        foreach ($criteria as $name => $query) {
            foreach ($query->toBase()->get() as $row) {
                $counts[(int) $row->company_id][$name] = (int) $row->total;
            }
        }

        return $counts;
    }
}
