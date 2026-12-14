<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class V20261212100000 extends AbstractMigration
{
    /**
     * OAuth 2.1 for the client mode of the MCP server: registered applications and the codes / refresh tokens
     * of the users. Not user_token on purpose: a token kept there would also open a session of the site
     */
    public function change(): void
    {
        $this->table('oauth_client', ['id' => false, 'primary_key' => 'uuid'])
            ->addColumn('uuid', 'uuid')
            ->addColumn('name', 'string', ['default' => ''])
            ->addColumn('redirect_uris', 'text')
            ->addColumn('date', 'datetime')
            ->create();

        $this->table('oauth_grant', ['id' => false, 'primary_key' => 'hash'])
            ->addColumn('hash', 'string', ['limit' => 64])
            ->addColumn('type', 'string', ['limit' => 16])
            ->addColumn('client_uuid', 'uuid')
            ->addColumn('user_uuid', 'uuid')
            ->addColumn('data', 'text')
            ->addColumn('expires', 'datetime')
            ->addIndex(['client_uuid'])
            ->addIndex(['user_uuid'])
            ->create();
    }
}
