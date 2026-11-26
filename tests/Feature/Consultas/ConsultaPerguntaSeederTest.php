<?php

use App\Models\ConsultaPauta;
use App\Models\ConsultaPergunta;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('semeia a curadoria da fase 2 com cobertura declarada', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);

    expect(ConsultaPergunta::where('chave', 'quem_e')->first()->fontes)
        ->toContain('cadastro_pf', 'cadastro_quod', 'investigativa_cpf', 'participacao_societaria', 'renda_presumida')
        ->and(ConsultaPergunta::where('chave', 'veiculos_no_nome')->first())
        ->cobertura->toBe('sem_entrega')
        ->and(ConsultaPergunta::where('chave', 'dinheiro_esquecido')->first()->fontes)
        ->toEqual(['bcb_valores_receber']);
});

it('mantém pesquisa_previa_bens fora do padrão e dentro das fontes', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);

    foreach (['onde_esta', 'capacidade_de_pagar', 'imoveis_no_nome'] as $chave) {
        $p = ConsultaPergunta::where('chave', $chave)->first();
        expect($p->fontes)->toContain('pesquisa_previa_bens')
            ->and($p->padrao)->not->toContain('pesquisa_previa_bens');
    }
    foreach (['veiculos_no_nome', 'marcas', 'obra_regular'] as $chave) {
        $p = ConsultaPergunta::where('chave', $chave)->first();
        expect($p->cobertura)->toBe('sem_entrega')->and($p->padrao)->toBe([]);
    }
});

it('semeia as pautas apontando para chaves de pergunta, nunca para fontes', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    $socio = ConsultaPauta::where('chave', 'socio_futuro')->first();
    $chaves = $socio->perguntas->pluck('pergunta_chave')->all();

    // 9 desde 26/11/2026: entrou `contato_empresa` (conversa 46 da Clara).
    expect(ConsultaPauta::count())->toBe(9)
        ->and($chaves)->toContain('quem_e', 'empresas_do_socio', 'imoveis_no_nome', 'processos_{uf}')
        ->and($chaves)->not->toContain('dinheiro_esquecido');
});

it('é idempotente: rodar duas vezes não duplica', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    $antes = [ConsultaPergunta::count(), ConsultaPauta::count(), \DB::table('consulta_pauta_perguntas')->count()];
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);

    expect([ConsultaPergunta::count(), ConsultaPauta::count(), \DB::table('consulta_pauta_perguntas')->count()])->toBe($antes);
});

it('preserva edição do admin e não repõe nem reordena pauta com itens', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);

    ConsultaPergunta::where('chave', 'quem_e')->update(['rotulo' => 'Editado', 'padrao' => ['cadastro']]);
    $execucao = ConsultaPauta::where('chave', 'execucao')->first();
    $total = $execucao->perguntas()->count();
    $execucao->perguntas()->where('pergunta_chave', 'falencia')->delete();

    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);

    $quem = ConsultaPergunta::where('chave', 'quem_e')->first();
    expect($quem->rotulo)->toBe('Editado')
        ->and($quem->padrao)->toBe(['cadastro'])
        // pauta com itens: comportamento esperado é NÃO corrigir (a tela admin é o editor)
        ->and($execucao->perguntas()->count())->toBe($total - 1);
});

it('recupera pauta que ficou vazia', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);
    $pauta = ConsultaPauta::where('chave', 'locatario')->first();
    $esperado = $pauta->perguntas()->count();
    $pauta->perguntas()->delete();

    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);

    expect($pauta->perguntas()->count())->toBe($esperado);
});

it('tem integridade: chaves existem no catálogo, padrão está nas fontes e nunca marca fonte indisponível', function () {
    $this->seed(\Database\Seeders\ConsultaPerguntaSeeder::class);

    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $existentes = [];
    foreach ([null, 'PF', 'PJ'] as $tipo) {
        foreach ($catalogo->grupos($tipo) as $grupo) {
            foreach ($grupo['fontes'] as $fonte) {
                $existentes[$fonte['chave']] = true;
            }
        }
    }

    // 44 desde 26/11/2026: `contato_da_empresa` e `contato_por_setor` (conversa 46 da Clara).
    expect(ConsultaPergunta::count())->toBe(44);
    foreach (ConsultaPergunta::all() as $p) {
        foreach ($p->fontes as $f) {
            expect(isset($existentes[$f]))->toBeTrue("{$p->chave}: fonte {$f} não existe no catálogo");
        }
        expect(array_diff($p->padrao, $p->fontes))->toBe([], "{$p->chave}: padrao fora de fontes");
    }

    $indisponiveis = ['antecedentes_sp', 'mte_certidao_debitos', 'cenprot_sp_protestos', 'historico_veicular',
        'inpi_marcas_titular', 'cnd_obra', 'sigef_parcelas', 'geosampa_areas_contaminadas', 'geosampa_tca',
        'geosampa_vegetacao_significativa', 'falencias'];
    foreach (ConsultaPergunta::all() as $p) {
        expect(array_intersect($p->padrao, $indisponiveis))->toBe([], "{$p->chave}: padrao marca fonte indisponível");
    }
});
