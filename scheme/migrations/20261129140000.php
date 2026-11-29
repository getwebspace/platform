<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class V20261129140000 extends AbstractMigration
{
    /**
     * The document templates of the orders (reference "document") were written with Bootstrap, the panel has Tailwind:
     * the classes of the stored templates are replaced (a template written by hand keeps its text, only the classes change)
     */
    public function up(): void
    {
        foreach ($this->fetchAll("SELECT uuid, value FROM reference WHERE type = 'document'") as $row) {
            $value = json_decode((string) $row['value'], true);

            if (!is_array($value) || !isset($value['template'])) {
                continue;
            }

            $template = $this->convert((string) $value['template']);

            if ($template !== $value['template']) {
                $value['template'] = $template;
                $this->execute(sprintf(
                    'UPDATE reference SET value = %s WHERE uuid = %s',
                    $this->getAdapter()->getConnection()->quote(json_encode($value, JSON_UNESCAPED_UNICODE)),
                    $this->getAdapter()->getConnection()->quote($row['uuid'])
                ));
            }
        }
    }

    public function down(): void
    {
        // the old classes are not restored: nothing in the panel styles them
    }

    private function convert(string $html): string
    {
        $map = ['row' => 'grid grid-cols-12 gap-x-4', 'd-none' => 'hidden', 'd-md-block' => 'md:block', 'font-weight-bold' => 'font-bold',
            'bg-grey1' => 'bg-muted/50', 'bg-grey2' => 'bg-muted', 'border-top' => 'border-t', 'border-bottom' => 'border-b'];
        $html = preg_replace_callback('/class="([^"]*)"/', function ($m) use ($map) {
            $c = $m[1];
            if (preg_match('/(^|\s)row\s+border-top(\s|$)/', $c)) { $c = preg_replace('/(^|\s)row\s+border-top/', '$1grid grid-cols-12', $c); }
            return 'class="' . preg_replace_callback('/(?<![\w-])(row|d-none|d-md-block|font-weight-bold|bg-grey1|bg-grey2|border-top|border-bottom|col-md-\d+|col-\d+)(?![\w-])/', function ($t) use ($map) {
                $w = $t[0];
                if (isset($map[$w])) return $map[$w];
                if (preg_match('/^col-(\d+)$/', $w, $n)) return 'col-span-' . $n[1];
                return preg_replace('/^col-md-(\d+)$/', 'md:col-span-$1', $w);
            }, $c) . '"';
        }, $html);
        return str_replace('<h3 class="font-bold">', '<h3 class="text-xl font-bold">', $html);
    }
}
