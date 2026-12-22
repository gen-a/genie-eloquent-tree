<?php

declare(strict_types=1);

namespace Genie\EloquentTree\Tests;

use Genie\EloquentTree\HasTree;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

final class HasTreeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => env('DB_CONNECTION', 'mysql')]);

        $this->dropTables();

        Schema::create('tree_items', static function ($table): void {
            $table->increments('id');
            $table->unsignedInteger('parent_id')->nullable();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->softDeletes();
        });

        Schema::create('tree_item_details', static function ($table): void {
            $table->increments('id');
            $table->unsignedInteger('tree_item_id');
            $table->string('note');
        });

        Schema::create('tree_custom_items', static function ($table): void {
            $table->increments('id');
            $table->unsignedInteger('category_parent_id')->nullable();
            $table->string('name');
            $table->softDeletes();
        });

        Schema::create('tree_uuid_items', static function ($table): void {
            $table->uuid('id')->primary();
            $table->uuid('parent_id')->nullable();
            $table->string('name');
        });

        Schema::create('tree_ulid_items', static function ($table): void {
            $table->ulid('id')->primary();
            $table->ulid('parent_id')->nullable();
            $table->string('name');
        });

        Schema::create('tree_zero_items', static function ($table): void {
            $table->unsignedInteger('id')->primary();
            $table->unsignedInteger('parent_id')->nullable();
            $table->string('name');
        });

        TreeItem::query()->insert([
            ['id' => 1, 'parent_id' => null, 'name' => 'Root', 'is_active' => 1, 'sort_order' => 10],
            ['id' => 2, 'parent_id' => 1, 'name' => 'Child A', 'is_active' => 0, 'sort_order' => 20],
            ['id' => 3, 'parent_id' => 1, 'name' => 'Child B', 'is_active' => 1, 'sort_order' => 30],
            ['id' => 4, 'parent_id' => 2, 'name' => 'Grandchild', 'is_active' => 1, 'sort_order' => 40],
            ['id' => 5, 'parent_id' => null, 'name' => 'Other root', 'is_active' => 1, 'sort_order' => 50],
        ]);

        DB::table('tree_item_details')->insert([
            ['tree_item_id' => 1, 'note' => 'Root detail'],
            ['tree_item_id' => 2, 'note' => 'Child detail'],
        ]);

        CustomTreeItem::query()->insert([
            ['id' => 1, 'category_parent_id' => null, 'name' => 'Custom root'],
            ['id' => 2, 'category_parent_id' => 1, 'name' => 'Custom child'],
            ['id' => 3, 'category_parent_id' => 2, 'name' => 'Custom grandchild'],
        ]);

        UuidTreeItem::query()->insert([
            ['id' => '11111111-1111-4111-8111-111111111111', 'parent_id' => null, 'name' => 'UUID root'],
            ['id' => '22222222-2222-4222-8222-222222222222', 'parent_id' => '11111111-1111-4111-8111-111111111111', 'name' => 'UUID child'],
            ['id' => '33333333-3333-4333-8333-333333333333', 'parent_id' => '22222222-2222-4222-8222-222222222222', 'name' => 'UUID grandchild'],
        ]);

        UlidTreeItem::query()->insert([
            ['id' => '01JGFJJZ00A1B2C3D4E5F6G7H8', 'parent_id' => null, 'name' => 'ULID root'],
            ['id' => '01JGFJJZ00A1B2C3D4E5F6G7H9', 'parent_id' => '01JGFJJZ00A1B2C3D4E5F6G7H8', 'name' => 'ULID child'],
            ['id' => '01JGFJJZ00A1B2C3D4E5F6G7HA', 'parent_id' => '01JGFJJZ00A1B2C3D4E5F6G7H9', 'name' => 'ULID grandchild'],
        ]);

        ZeroTreeItem::query()->insert([
            ['id' => 0, 'parent_id' => null, 'name' => 'Zero root'],
            ['id' => 1, 'parent_id' => 0, 'name' => 'Zero child'],
        ]);
    }

    protected function tearDown(): void
    {
        $this->dropTables();

        parent::tearDown();
    }

    private function dropTables(): void
    {
        Schema::dropIfExists('tree_zero_items');
        Schema::dropIfExists('tree_ulid_items');
        Schema::dropIfExists('tree_uuid_items');
        Schema::dropIfExists('tree_item_details');
        Schema::dropIfExists('tree_custom_items');
        Schema::dropIfExists('tree_items');
    }

    public function test_it_returns_root_models_with_nested_eloquent_collections(): void
    {
        $tree = TreeItem::query()->orderBy('id')->tree();

        self::assertCount(2, $tree);
        self::assertSame('Root', $tree[0]->name);
        self::assertInstanceOf(\Illuminate\Database\Eloquent\Collection::class, $tree);
        self::assertInstanceOf(\Illuminate\Database\Eloquent\Collection::class, $tree[0]->children);
        self::assertSame(['Child A', 'Child B'], $tree[0]->children->pluck('name')->all());
        self::assertSame('Grandchild', $tree[0]->children[0]->children[0]->name);
        self::assertTrue($tree[0]->relationLoaded('children'));
    }

    public function test_it_builds_and_traverses_the_tree_using_a_single_query(): void
    {
        $connection = DB::connection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        $tree = TreeItem::query()->orderBy('id')->tree();

        // Traverse every level and verify that children were attached in memory.
        self::assertTrue($tree[0]->relationLoaded('children'));
        self::assertTrue($tree[0]->children[0]->relationLoaded('children'));
        self::assertTrue($tree[0]->children[0]->children[0]->relationLoaded('children'));
        self::assertInstanceOf(
            \Illuminate\Database\Eloquent\Collection::class,
            $tree[0]->children[0]->children[0]->children,
        );
        self::assertCount(0, $tree[0]->children[0]->children[0]->children);

        self::assertCount(
            1,
            $connection->getQueryLog(),
            'Building and traversing the complete tree should execute only the initial SELECT.',
        );
    }

    public function test_it_preserves_model_attributes_and_applies_attribute_casts(): void
    {
        $tree = TreeItem::query()->orderBy('id')->tree();

        self::assertTrue($tree[0]->is_active);
        self::assertIsBool($tree[0]->is_active);
        self::assertSame(10, $tree[0]->sort_order);
        self::assertFalse($tree[0]->children[0]->is_active);
        self::assertIsBool($tree[0]->children[0]->is_active);
        self::assertSame(20, $tree[0]->children[0]->sort_order);
        self::assertSame('Child A', $tree[0]->children[0]->name);
        self::assertSame(2, $tree[0]->children[0]->getKey());
    }

    public function test_it_preserves_other_eager_loaded_relationships(): void
    {
        $tree = TreeItem::query()
            ->with('detail')
            ->orderBy('id')
            ->tree();

        self::assertTrue($tree[0]->relationLoaded('detail'));
        self::assertSame('Root detail', $tree[0]->detail->note);
        self::assertTrue($tree[0]->children[0]->relationLoaded('detail'));
        self::assertSame('Child detail', $tree[0]->children[0]->detail->note);
    }

    public function test_it_supports_select_with_required_tree_columns_and_preserves_casts(): void
    {
        $tree = TreeItem::query()
            ->select(['id', 'parent_id', 'name', 'is_active', 'sort_order'])
            ->orderBy('id')
            ->tree();

        self::assertCount(2, $tree);
        self::assertSame('Root', $tree[0]->name);
        self::assertTrue($tree[0]->is_active);
        self::assertSame(10, $tree[0]->sort_order);
        self::assertSame('Child A', $tree[0]->children[0]->name);
        self::assertFalse($tree[0]->children[0]->is_active);
        self::assertSame(20, $tree[0]->children[0]->sort_order);
    }

    public function test_it_rejects_a_query_that_does_not_select_the_primary_key(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The query must select the primary key [id].');

        TreeItem::query()
            ->select(['name'])
            ->tree();
    }

    public function test_it_rejects_a_query_that_does_not_select_the_parent_key(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The query must select the parent key [parent_id].');

        TreeItem::query()
            ->select(['id', 'name'])
            ->tree();
    }

    public function test_it_builds_a_tree_when_both_keys_and_other_columns_are_selected(): void
    {
        $tree = TreeItem::query()
            ->select(['id', 'parent_id', 'name'])
            ->orderBy('id')
            ->tree();

        self::assertCount(2, $tree);
        self::assertSame('Root', $tree[0]->name);
        self::assertSame('Child A', $tree[0]->children[0]->name);
        self::assertSame('Grandchild', $tree[0]->children[0]->children[0]->name);
    }

    public function test_it_returns_an_empty_collection_for_an_empty_query_result(): void
    {
        $tree = TreeItem::query()
            ->where('id', '>', 999999)
            ->tree();

        self::assertInstanceOf(\Illuminate\Database\Eloquent\Collection::class, $tree);
        self::assertCount(0, $tree);
    }

    public function test_it_returns_the_requested_root_and_all_descendants(): void
    {
        $tree = TreeItem::query()->orderBy('id')->tree(1);

        self::assertCount(1, $tree);
        self::assertSame(1, $tree[0]->getKey());
        self::assertSame(['Child A', 'Child B'], $tree[0]->children->pluck('name')->all());
        self::assertSame('Grandchild', $tree[0]->children[0]->children[0]->name);
    }

    public function test_it_returns_a_leaf_as_a_subtree_with_empty_children(): void
    {
        $tree = TreeItem::query()->tree(3);

        self::assertCount(1, $tree);
        self::assertSame('Child B', $tree[0]->name);
        self::assertTrue($tree[0]->relationLoaded('children'));
        self::assertCount(0, $tree[0]->children);
    }

    public function test_it_distinguishes_null_zero_and_empty_string_root_ids(): void
    {
        $allRoots = ZeroTreeItem::query()->orderBy('id')->tree();
        $zeroRoot = ZeroTreeItem::query()->orderBy('id')->tree(0);
        $emptyString = ZeroTreeItem::query()->orderBy('id')->tree('');

        self::assertCount(1, $allRoots);
        self::assertSame('Zero root', $allRoots[0]->name);
        self::assertCount(1, $zeroRoot);
        self::assertSame(0, $zeroRoot[0]->getKey());
        self::assertSame('Zero child', $zeroRoot[0]->children[0]->name);
        self::assertCount(0, $emptyString);
    }

    public function test_it_returns_a_subtree_for_the_requested_root(): void
    {
        $tree = TreeItem::query()->orderBy('id')->tree(2);

        self::assertCount(1, $tree);
        self::assertSame(2, $tree[0]->getKey());
        self::assertSame('Child A', $tree[0]->name);
        self::assertSame('Grandchild', $tree[0]->children[0]->name);
    }

    public function test_it_returns_an_empty_collection_when_the_root_is_not_found(): void
    {
        $tree = TreeItem::query()->tree(999);

        self::assertInstanceOf(\Illuminate\Database\Eloquent\Collection::class, $tree);
        self::assertCount(0, $tree);
    }

    public function test_it_applies_where_constraints_before_building_the_tree(): void
    {
        $tree = TreeItem::query()
            ->where('id', '<=', 4)
            ->orderBy('id')
            ->tree();

        self::assertCount(1, $tree);
        self::assertSame('Root', $tree[0]->name);
        self::assertSame(
            ['Child A', 'Child B'],
            $tree[0]->children->pluck('name')->all(),
        );
        self::assertSame('Grandchild', $tree[0]->children[0]->children[0]->name);
    }

    public function test_it_preserves_query_order_for_siblings(): void
    {
        $tree = TreeItem::query()
            ->where('id', '<=', 4)
            ->orderBy('sort_order', 'desc')
            ->tree();

        self::assertSame(
            ['Child B', 'Child A'],
            $tree[0]->children->pluck('name')->all(),
        );
    }

    public function test_it_applies_limit_to_the_models_loaded_before_tree_building(): void
    {
        $tree = TreeItem::query()
            ->orderBy('id')
            ->limit(3)
            ->tree();

        self::assertCount(1, $tree);
        self::assertSame(
            ['Child A', 'Child B'],
            $tree[0]->children->pluck('name')->all(),
        );

        // LIMIT applies to the flat SQL result. It can omit descendants
        // without making the remaining parent-child links structurally invalid.
        self::assertCount(0, $tree[0]->children[0]->children);
    }

    public function test_it_can_remove_a_global_scope_to_load_the_complete_tree(): void
    {
        $tree = ScopedTreeItem::query()
            ->withoutGlobalScope('hide_required_parent')
            ->orderBy('id')
            ->tree();

        self::assertCount(2, $tree);
        self::assertSame('Root', $tree[0]->name);
        self::assertSame('Child A', $tree[0]->children[0]->name);
        self::assertSame('Grandchild', $tree[0]->children[0]->children[0]->name);
    }

    public function test_it_rejects_a_tree_when_a_global_scope_hides_a_required_parent(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ScopedTreeItem::query()->tree();
    }

    public function test_it_rejects_a_tree_when_soft_deletes_hide_a_required_parent(): void
    {
        TreeItem::query()->findOrFail(2)->delete();

        $this->expectException(InvalidArgumentException::class);

        TreeItem::query()->tree();
    }

    public function test_it_can_include_soft_deleted_models_when_with_trashed_is_requested(): void
    {
        TreeItem::query()->findOrFail(2)->delete();

        $tree = TreeItem::withTrashed()->orderBy('id')->tree();

        self::assertSame('Child A', $tree[0]->children[0]->name);
        self::assertNotNull($tree[0]->children[0]->deleted_at);
        self::assertSame('Grandchild', $tree[0]->children[0]->children[0]->name);
    }

    public function test_database_rejects_duplicate_primary_keys_before_tree_construction(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);

        DB::table('tree_items')->insert([
            'id' => 1,
            'parent_id' => null,
            'name' => 'Duplicate root',
            'is_active' => 1,
            'sort_order' => 99,
        ]);
    }

    public function test_it_builds_a_wide_tree_with_one_query(): void
    {
        $rows = [];

        for ($id = 1000; $id < 2000; $id++) {
            $rows[] = [
                'id' => $id,
                'parent_id' => 1,
                'name' => 'Wide node '.$id,
                'is_active' => 1,
                'sort_order' => $id,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('tree_items')->insert($chunk);
        }

        $connection = DB::connection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        $tree = TreeItem::query()->orderBy('id')->tree();

        self::assertCount(2, $tree);
        self::assertSame('Root', $tree[0]->name);
        self::assertCount(1002, $tree[0]->children);
        self::assertSame('Wide node 1000', $tree[0]->children[2]->name);
        self::assertSame('Wide node 1999', $tree[0]->children[1001]->name);
        self::assertCount(
            1,
            $connection->getQueryLog(),
            'Building a wide tree should execute only the initial SELECT.',
        );
    }

    public function test_it_builds_and_traverses_a_deep_tree(): void
    {
        $rows = [];
        $parentId = 4;

        for ($id = 1000; $id < 1250; $id++) {
            $rows[] = [
                'id' => $id,
                'parent_id' => $parentId,
                'name' => 'Deep node '.$id,
                'is_active' => 1,
                'sort_order' => $id,
            ];

            $parentId = $id;
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('tree_items')->insert($chunk);
        }

        $connection = DB::connection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        $tree = TreeItem::query()->orderBy('id')->tree();

        // Root -> Child A -> Grandchild -> 250 generated descendants.
        $node = $tree[0]->children[0]->children[0];

        for ($depth = 0; $depth < 250; $depth++) {
            self::assertCount(1, $node->children);
            $node = $node->children[0];
        }

        self::assertSame('Deep node 1249', $node->name);
        self::assertCount(0, $node->children);
        self::assertCount(
            1,
            $connection->getQueryLog(),
            'Building and traversing a deep tree should execute only the initial SELECT.',
        );
    }

    public function test_it_rejects_a_node_whose_parent_is_missing_from_the_database_result(): void
    {
        DB::table('tree_items')->insert([
            'id' => 10,
            'parent_id' => 999,
            'name' => 'Orphan',
            'is_active' => 1,
            'sort_order' => 60,
        ]);

        $this->expectException(InvalidArgumentException::class);

        TreeItem::query()->orderBy('id')->tree();
    }

    public function test_it_rejects_a_cycle_in_the_parent_relationships(): void
    {
        DB::table('tree_items')->insert([
            [
                'id' => 10,
                'parent_id' => 11,
                'name' => 'Cycle A',
                'is_active' => 1,
                'sort_order' => 60,
            ],
            [
                'id' => 11,
                'parent_id' => 10,
                'name' => 'Cycle B',
                'is_active' => 1,
                'sort_order' => 70,
            ],
        ]);

        $this->expectException(InvalidArgumentException::class);

        TreeItem::query()->orderBy('id')->tree();
    }

    public function test_it_treats_zero_parent_id_as_a_non_root_reference(): void
    {
        DB::table('tree_items')->insert([
            'id' => 10,
            'parent_id' => 0,
            'name' => 'Zero parent reference',
            'is_active' => 1,
            'sort_order' => 60,
        ]);

        $this->expectException(InvalidArgumentException::class);

        TreeItem::query()->where('id', 10)->tree();
    }

    public function test_it_rejects_a_query_that_excludes_a_required_parent(): void
    {
        $this->expectException(InvalidArgumentException::class);

        TreeItem::query()
            ->where('id', 4)
            ->tree();
    }

    public function test_it_supports_a_custom_parent_key(): void
    {
        $tree = CustomTreeItem::query()->orderBy('id')->tree();

        self::assertCount(1, $tree);
        self::assertSame('Custom root', $tree[0]->name);
        self::assertSame('Custom child', $tree[0]->children[0]->name);
        self::assertSame('Custom grandchild', $tree[0]->children[0]->children[0]->name);
    }

    public function test_custom_parent_key_tree_rejects_a_global_scope_that_hides_a_parent(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ScopedCustomTreeItem::query()->tree();
    }

    public function test_custom_parent_key_tree_rejects_a_soft_deleted_parent(): void
    {
        CustomTreeItem::query()->findOrFail(2)->delete();

        $this->expectException(InvalidArgumentException::class);

        CustomTreeItem::query()->tree();
    }

    public function test_custom_parent_key_tree_includes_soft_deleted_parent_with_trashed(): void
    {
        CustomTreeItem::query()->findOrFail(2)->delete();

        $tree = CustomTreeItem::withTrashed()->orderBy('id')->tree();

        self::assertSame('Custom root', $tree[0]->name);
        self::assertSame('Custom child', $tree[0]->children[0]->name);
        self::assertNotNull($tree[0]->children[0]->deleted_at);
        self::assertSame('Custom grandchild', $tree[0]->children[0]->children[0]->name);
    }

    public function test_parent_and_children_relationships_use_the_custom_parent_key(): void
    {
        $root = CustomTreeItem::query()->findOrFail(1);
        $child = CustomTreeItem::query()->findOrFail(2);

        self::assertSame('Custom root', $child->parent->name);
        self::assertSame(['Custom child'], $root->children->pluck('name')->all());
    }

    public function test_it_supports_uuid_primary_keys(): void
    {
        $rootId = '11111111-1111-4111-8111-111111111111';

        $tree = UuidTreeItem::query()->orderBy('id')->tree();

        self::assertCount(1, $tree);
        self::assertSame($rootId, $tree[0]->getKey());
        self::assertSame('UUID child', $tree[0]->children[0]->name);
        self::assertSame('UUID grandchild', $tree[0]->children[0]->children[0]->name);

        $subtree = UuidTreeItem::query()->tree('22222222-2222-4222-8222-222222222222');

        self::assertCount(1, $subtree);
        self::assertSame('UUID child', $subtree[0]->name);
        self::assertSame('UUID grandchild', $subtree[0]->children[0]->name);
    }

    public function test_it_supports_ulid_primary_keys(): void
    {
        $rootId = '01JGFJJZ00A1B2C3D4E5F6G7H8';

        $tree = UlidTreeItem::query()->orderBy('id')->tree();

        self::assertCount(1, $tree);
        self::assertSame($rootId, $tree[0]->getKey());
        self::assertSame('ULID child', $tree[0]->children[0]->name);
        self::assertSame('ULID grandchild', $tree[0]->children[0]->children[0]->name);

        $subtree = UlidTreeItem::query()->tree('01JGFJJZ00A1B2C3D4E5F6G7H9');

        self::assertCount(1, $subtree);
        self::assertSame('ULID child', $subtree[0]->name);
        self::assertSame('ULID grandchild', $subtree[0]->children[0]->name);
    }
}

final class TreeItem extends Model
{
    use HasTree;
    use SoftDeletes;

    protected $table = 'tree_items';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function detail()
    {
        return $this->hasOne(TreeItemDetail::class, 'tree_item_id');
    }
}

final class ScopedTreeItem extends Model
{
    use HasTree;

    protected $table = 'tree_items';

    public $timestamps = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::addGlobalScope('hide_required_parent', static function (Builder $query): void {
            $query->where('id', '!=', 2);
        });
    }
}

final class TreeItemDetail extends Model
{
    protected $table = 'tree_item_details';

    public $timestamps = false;

    protected $guarded = [];
}

final class CustomTreeItem extends Model
{
    use HasTree;
    use SoftDeletes;

    protected $table = 'tree_custom_items';

    public $timestamps = false;

    protected $guarded = [];

    protected function getTreeParentKey(): string
    {
        return 'category_parent_id';
    }
}

final class ScopedCustomTreeItem extends Model
{
    use HasTree;

    protected $table = 'tree_custom_items';

    public $timestamps = false;

    protected $guarded = [];

    protected function getTreeParentKey(): string
    {
        return 'category_parent_id';
    }

    protected static function booted(): void
    {
        static::addGlobalScope('hide_required_parent', static function (Builder $query): void {
            $query->where('id', '!=', 2);
        });
    }
}

final class ZeroTreeItem extends Model
{
    use HasTree;

    protected $table = 'tree_zero_items';

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'int';

    protected $guarded = [];
}

final class UuidTreeItem extends Model
{
    use HasTree;

    protected $table = 'tree_uuid_items';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}

final class UlidTreeItem extends Model
{
    use HasTree;

    protected $table = 'tree_ulid_items';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
