<?php

declare(strict_types=1);

// Sem token e sem banco: /up só diz que o PHP está no ar. Quem confere banco e fila é /pronto.
it('responde 200 em /up quando a aplicação está no ar', function () {
    $this->get('/up')->assertOk();
});
