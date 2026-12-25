<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class SpringsBackfillCreatedBy extends Command
{
    protected $signature = 'springs:backfill-created-by {--dry-run : Only count, change nothing}';

    protected $description = 'Fill in who added each water source from its revision history';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $matched = 0;
        $withoutAuthor = 0;
        $ambiguous = 0;

        // Only the revision that adds a source has new coordinates and no old ones.
        DB::table('spring_revisions')
            ->join('springs', 'springs.id', '=', 'spring_revisions.spring_id')
            ->where('spring_revisions.revision_type', 'user')
            ->whereNull('spring_revisions.old_latitude')
            ->whereNull('spring_revisions.old_longitude')
            ->whereNotNull('spring_revisions.new_latitude')
            ->whereNotNull('spring_revisions.new_longitude')
            ->whereNull('springs.created_by')
            ->whereNull('springs.osm_node_id')
            ->whereNull('springs.osm_way_id')
            ->distinct()
            ->pluck('spring_revisions.spring_id')
            ->chunk(500)
            ->each(function (Collection $springIds) use ($dryRun, &$matched, &$withoutAuthor, &$ambiguous): void {
                $histories = DB::table('spring_revisions')
                    ->leftJoin('users', 'users.id', '=', 'spring_revisions.user_id')
                    ->whereIn('spring_revisions.spring_id', $springIds)
                    ->get(['spring_revisions.*', 'users.id as author_id'])
                    ->groupBy('spring_id');

                foreach ($histories as $springId => $revisions) {
                    $creations = $revisions->filter(fn (object $revision): bool => $revision->revision_type === 'user'
                        && $revision->old_latitude === null && $revision->old_longitude === null
                        && $revision->new_latitude !== null && $revision->new_longitude !== null);
                    $creation = $creations->first();

                    if ($creations->count() !== 1
                        || $revisions->contains(fn (object $revision): bool => $revision->created_at < $creation->created_at)) {
                        $ambiguous++;

                        continue;
                    }

                    if ($creation->author_id === null) {
                        $withoutAuthor++;

                        continue;
                    }

                    $matched++;

                    if (! $dryRun) {
                        // Not through the model: this must not look like an edit of the source.
                        DB::table('springs')
                            ->where('id', $springId)
                            ->whereNull('created_by')
                            ->update(['created_by' => $creation->author_id]);
                    }
                }
            });

        $this->line(($dryRun ? 'Would fill in' : 'Filled in')." {$matched} water sources.");
        $this->line("Left empty: {$withoutAuthor} without a known author, {$ambiguous} with an unclear history.");

        return self::SUCCESS;
    }
}
