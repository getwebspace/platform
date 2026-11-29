<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class V20261129120000 extends AbstractMigration
{
    /**
     * Who changed an order and what: a row per save in the panel (a new order, an edit, a move to another status)
     */
    public function up(): void
    {
        $this->table('catalog_order_history', ['id' => false, 'primary_key' => 'uuid'])
            ->addColumn('uuid', 'char', ['limit' => 36])
            ->addColumn('order_uuid', 'char', ['limit' => 36])
            ->addColumn('user_uuid', 'char', ['limit' => 36, 'null' => true, 'default' => null])
            ->addColumn('event', 'string', ['limit' => 32, 'default' => 'update'])
            ->addColumn('changes', 'text', ['default' => '{}'])
            ->addColumn('date', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addIndex('order_uuid')
            ->create();
    }

    public function down(): void
    {
        $this->table('catalog_order_history')->drop()->save();
    }
}
