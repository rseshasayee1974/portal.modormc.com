<?php
/**
 * Author: ragul-onemodo
 * Created: 2026-12-01 13:49:01 (Asia/Calcutta, UTC+05:30)
 */

namespace App\Support;

use App\Traits\BatchesAppendedChecks;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Before serializing, answers every batched check (see BatchesAppendedChecks) for
 * this collection and all loaded relations below it with one query per check, so
 * nested lists such as quotations -> items are covered too.
 */
class BatchedChecksCollection extends Collection
{
    private const CHUNK = 1000;

    /** @var array<class-string, bool> */
    private static array $batchesChecks = [];

    public function primeBatchedChecks(): static
    {
        $byClass = [];
        $seen = [];
        $this->collectModels($this->all(), $byClass, $seen);

        foreach ($byClass as $class => $models) {
            foreach ($class::batchedChecks() as $attribute => [$column, $resolve]) {
                $pending = array_filter($models, fn (Model $model) => $model->needsBatchedCheck($attribute));
                if (!$pending) {
                    continue;
                }
                $keys = array_values(array_unique(array_filter(
                    array_map(fn (Model $model) => $model->getAttribute($column), $pending),
                    fn ($key) => $key !== null
                )));
                $matches = [];
                foreach (array_chunk($keys, self::CHUNK) as $chunk) {
                    foreach ($resolve($chunk) as $key) {
                        $matches[(string) $key] = true;
                    }
                }
                foreach ($pending as $model) {
                    $key = $model->getAttribute($column);
                    $model->setBatchedCheck($attribute, $key !== null && isset($matches[(string) $key]));
                }
            }
        }

        return $this;
    }

    public function toArray(): array
    {
        $this->primeBatchedChecks();

        return parent::toArray();
    }

    public function jsonSerialize(): array
    {
        $this->primeBatchedChecks();

        return parent::jsonSerialize();
    }

    /**
     * @param  array<string, list<Model>>  $byClass
     * @param  array<int, true>  $seen
     */
    private function collectModels(iterable $models, array &$byClass, array &$seen): void
    {
        foreach ($models as $model) {
            if (!$model instanceof Model || isset($seen[spl_object_id($model)])) {
                continue;
            }
            $seen[spl_object_id($model)] = true;
            if (self::$batchesChecks[$model::class] ??= in_array(BatchesAppendedChecks::class, class_uses_recursive($model), true)) {
                $byClass[$model::class][] = $model;
            }
            foreach ($model->getRelations() as $related) {
                if ($related instanceof Model) {
                    $this->collectModels([$related], $byClass, $seen);
                } elseif (is_iterable($related)) {
                    $this->collectModels($related, $byClass, $seen);
                }
            }
        }
    }
}
