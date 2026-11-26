<?php

// Guarda permanente: garante que a suíte NUNCA roda contra o banco de produção.
// O container de prod define DB_DATABASE=oficialdata como env real; phpunit.xml usa
// <server force="true"> p/ forçar oficialdata_test. Se este teste falhar, NÃO rode a
// suíte (risco de wipe via RefreshDatabase). Ver memory feedback_phpunit_server_vars.
it('nunca conecta no banco de produção durante testes', function () {
    expect(config('app.env'))->toBe('testing');
    // Banco de teste = oficialdata_test ou uma variante dele (oficialdata_test_api, o banco
    // próprio de cada worktree em scripts/agente/container, etc.). Nunca o de produção.
    $banco = \Illuminate\Support\Facades\DB::connection()->getDatabaseName();
    expect($banco)->toMatch('/^oficialdata_test(_[a-z0-9_]+)?$/');
    expect($banco)->not->toBe('oficialdata');
});
