<?php

namespace PXP\Data\Migrations;

use Closure;
use PXP\Data\DB;

final class Migration
{
    /**
     * @param  Closure(DB): void  $up
     */
    public function __construct(private Closure $up) {}

    public function up(DB $db): void
    {
        ($this->up)($db);
    }
}
