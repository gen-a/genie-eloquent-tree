# Genie Eloquent Tree

Laravel Eloquent integration for [`genie/tree`](https://packagist.org/packages/genie/tree).

## Requirements

- PHP 8.3 or later
- Laravel 13 (`illuminate/database`)
- `genie/tree` 0.1 or later

## Installation

```bash
composer require genie/eloquent-tree
```

## Usage

Add `HasTree` to an Eloquent model using an adjacency-list structure:

```php
use Genie\EloquentTree\HasTree;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasTree;
}
```

Build a tree from the current query:

```php
$categories = Category::query()->tree();
```

The result is an Eloquent Collection containing root models. Each model has an already-loaded `children` relation, also an Eloquent Collection. The models remain ordinary Eloquent models with their attributes, casts and other relationships intact.

Build a subtree rooted at a particular model key:

```php
$categoryTree = Category::query()->tree($categoryId);
```

This returns a collection containing the requested root and its descendants, or an empty collection if the root is not in the query result.

The trait also provides conventional `parent()` and `children()` Eloquent relationships. The `children` relation is populated in memory by `tree()`.

## Custom parent key

Override `getTreeParentKey()` in the model:

```php
protected function getTreeParentKey(): string
{
    return 'category_parent_id';
}
```

The model's configured Eloquent primary key is used automatically.

## Query and integrity rules

`tree()` builds the hierarchy from exactly the models returned by the current query, so query constraints and ordering are respected.

The result must be a complete hierarchy: every returned non-root model must have its parent in the same result. If a query excludes a required parent, `genie/tree` rejects the incomplete hierarchy with `InvalidArgumentException` rather than silently re-parenting records.

For a subtree, the query must include the requested root, all its descendants, and all ancestors of the requested root up to the top-level root.

The query must select both the model's primary key and the configured parent key. Missing columns result in an `InvalidArgumentException`.

The tree is built in memory after one query. Accessing the returned `children` relations does not issue additional SQL queries.

## License

This package is open-sourced software licensed under the [MIT license](LICENSE).