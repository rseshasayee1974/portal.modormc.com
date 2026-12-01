<?php
/**
 * Author: ragul-onemodo
 * Created: 2026-12-01 13:49:01 (Asia/Calcutta, UTC+05:30)
 */

namespace App\Traits;

use App\Support\BatchedChecksCollection;
use Closure;

/**
 * Lets appended yes/no attributes (is_in_use, has_salesorders, ...) be answered
 * for a whole collection with one query, instead of one query per row when the
 * collection is serialized.
 *
 * The model declares batchedChecks(): attribute => [key column, resolver]. The
 * resolver receives the distinct non-null key values and returns those for which
 * the check is true. The accessor wraps its original single-row query in
 * batchedCheck(), which is used for models that were never part of a collection.
 */
trait BatchesAppendedChecks
{
    /** @var array<string, bool> */
    protected array $batchedCheckValues = [];

    /** @return array<string, array{0: string, 1: Closure(array): array}> */
    abstract public static function batchedChecks(): array;

    public function newCollection(array $models = []): BatchedChecksCollection
    {
        return new BatchedChecksCollection($models);
    }

    /** Whether serializing this model would compute the attribute (honours visible/hidden). */
    public function needsBatchedCheck(string $attribute): bool
    {
        return !array_key_exists($attribute, $this->batchedCheckValues)
            && in_array($attribute, $this->getArrayableAppends(), true);
    }

    public function hasBatchedCheck(string $attribute): bool
    {
        return array_key_exists($attribute, $this->batchedCheckValues);
    }

    public function setBatchedCheck(string $attribute, bool $value): void
    {
        $this->batchedCheckValues[$attribute] = $value;
    }

    protected function batchedCheck(string $attribute, Closure $single): bool
    {
        return $this->batchedCheckValues[$attribute] ??= (bool) $single();
    }
}
