<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class V20261129130000 extends AbstractMigration
{
    /**
     * reCAPTCHA is gone (the forms are guarded by FormGuard): the per-form flag and the keys are no longer used
     */
    public function up(): void
    {
        $this->execute("DELETE FROM params WHERE name IN ('recaptcha_is_enabled', 'recaptcha_public', 'recaptcha_private')");

        $this->table('form')->removeColumn('recaptcha')->update();
    }

    public function down(): void
    {
        $this->table('form')->addColumn('recaptcha', 'boolean', ['default' => true])->update();
    }
}
