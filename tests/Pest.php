<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Testes de Feature sobem o Laravel e usam o banco, que é desfeito a cada teste.
// Testes de Unit rodam PHP puro, sem framework, e por isso são mais rápidos.
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
