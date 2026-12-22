<?php

declare(strict_types=1);

namespace Genie\EloquentTree\Tests\Fixtures;

use Genie\EloquentTree\HasTree;
use Illuminate\Database\Eloquent\Model;

final class TreeModel extends Model
{
    use HasTree;

    protected $table = 'tree_items';

    protected $guarded = [];
}
