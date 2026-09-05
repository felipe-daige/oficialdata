<?php

// Guarda permanente: garante que a suíte NUNCA roda contra o banco de produção.
// O container de prod define DB_DATABASE=oficialdata como env real; phpunit.xml usa
// <server force="true"> p/ forçar oficialdata_test. Se este teste falhar, NÃO rode a
// suíte (risco de wipe via RefreshDatabase). Ver memory feedback_phpunit_server_vars.
it('nunca conecta no banco de produção durante testes', function () {
    expect(config('app.env'))->toBe('testing');
    expect(\Illuminate\Support\Facades\DB::connection()->getDatabaseName())->toBe('oficialdata_test');
    expect(\Illuminate\Support\Facades\DB::connection()->getDatabaseName())->not->toBe('oficialdata');
});
