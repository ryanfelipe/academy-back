<?php

declare(strict_types=1);
use Tests\TestCase;

/*
 * Os testes de Feature rodam no TestCase do Laravel, em SQLite na memória e
 * sem migrations (as tabelas são do sistemb-back): cada arquivo monta as
 * tabelas de que precisa com os helpers de `tests/Support/schema.php`.
 */
uses(TestCase::class)->in('Feature');

require_once __DIR__.'/Support/schema.php';
