<?php

declare(strict_types=1);

namespace Genie\EloquentTree;

use Genie\Tree\Tree;
use Genie\Tree\TreeNode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * Adds adjacency-list tree support to an Eloquent model.
 *
 * The current query must return a complete tree (including every non-root
 * item's ancestors). Use tree() with a query that selects the full hierarchy.
 */
trait HasTree
{
    /**
     * Return the name of the model attribute that stores the parent key.
     * Override this method when the model uses a different column name.
     */
    protected function getTreeParentKey(): string
    {
        return 'parent_id';
    }

    /** @return HasMany<static, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(static::class, $this->getTreeParentKey(), $this->getKeyName());
    }

    /** @return BelongsTo<static, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(static::class, $this->getTreeParentKey(), $this->getKeyName());
    }

    /**
     * Build a tree from the models returned by the current query.
     *
     * Without $rootId, returns all root models. With $rootId, returns a
     * collection containing that root and its descendants, or an empty
     * collection when the root is not part of the query result.
     *
     * Every model receives an already-loaded `children` relation containing
     * an Eloquent Collection. No additional queries are executed while
     * traversing the returned hierarchy.
     *
     * @return Collection<int, static>
     */
    public function scopeTree(Builder $query, int|string|null $rootId = null): Collection
    {
        /** @var static $prototype */
        $prototype = $query->getModel();

        /** @var Collection<int, static> $models */
        $models = $query->get();

        if ($models->isEmpty()) {
            return $prototype->newCollection();
        }

        $keyName = $prototype->getKeyName();
        $parentKey = $prototype->getTreeParentKey();

        foreach ($models as $model) {
            $attributes = $model->getAttributes();

            if (! array_key_exists($keyName, $attributes)) {
                throw new InvalidArgumentException(
                    "The query must select the primary key [{$keyName}].",
                );
            }

            if (! array_key_exists($parentKey, $attributes)) {
                throw new InvalidArgumentException(
                    "The query must select the parent key [{$parentKey}].",
                );
            }
        }

        $tree = new Tree(
            $models,
            $keyName,
            $parentKey,
        );

        if ($rootId !== null) {
            $root = $tree->find($rootId);

            if ($root === null) {
                return $prototype->newCollection();
            }

            return $this->toModelCollection([$root]);
        }

        return $this->toModelCollection($tree->fetchNested()->children());
    }

    /** @param list<TreeNode> $nodes @return Collection<int, static> */
    private function toModelCollection(array $nodes): Collection
    {
        $models = [];

        foreach ($nodes as $node) {
            /** @var static $model */
            $model = $node->item;
            $model->setRelation('children', $this->toModelCollection($node->children()));
            $models[] = $model;
        }

        if ($models !== []) {
            /** @var static $first */
            $first = $models[0];
            return $first->newCollection($models);
        }

        return $this->newCollection();
    }
}
