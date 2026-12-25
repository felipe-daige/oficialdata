<?php

namespace App\Services\Relatorios;

use App\Services\Cartorio\LeituraMatricula;
use Illuminate\Support\Str;

/** Aplica a régua rural e reúne as respostas e os próximos passos a partir das mesmas evidências. */
final class ParecerTerra
{
    private const PERGUNTAS = [
        'dono' => ['Quem vende é o dono da terra?', 'Quem vende confere com a matrícula.', 'Matrícula'],
        'onus' => ['A terra tem ônus ou bloqueio?', 'A leitura não apontou bloqueio nem usufruto.', 'Matrícula'],
        'ambiental' => ['Tem problema ambiental?', 'O mapa não mostrou os riscos ambientais verificados.', 'Ibama, ICMBio, Funai, CNUC, PRODES e SINAFLOR'],
        'garantias' => ['A terra já garante algum empréstimo?', 'Não encontramos as garantias pesquisadas nem crédito rural a vencer.', 'Matrícula e Sicor'],
        'papeis' => ['Os papéis do imóvel estão em dia?', 'O CAR está ativo e os papéis informados foram localizados.', 'SICAR, Incra e Receita Federal'],
        'vendedor' => ['O vendedor tem dívidas ou processos?', 'As fontes consultadas não mostraram ocorrências relevantes para a compra.', 'Tribunais, cartórios de protesto e bases oficiais'],
        'divisa' => ['Algum vizinho disputa a divisa?', 'O mapa não mostrou outro cadastro sobre a área.', 'SICAR e SIGEF'],
    ];

    private const CONFIRMACAO_NECESSARIA = ['dono', 'onus', 'ambiental', 'garantias', 'vendedor'];

    public function avaliar(array $f, array $base): array
    {
        $leitura = ($f['leitura_status'] ?? null) === LeituraMatricula::STATUS_CONCLUIDA;
        $mapa = (array) ($f['mapa_bruto'] ?? []);
        $temas = (array) ($mapa['temas'] ?? []);
        $disponivel = fn (string $tema) => isset($temas[$tema]) && empty($temas[$tema]['faltantes']);
        $consultouAutorizacoes = $disponivel('supressao') && empty($temas['supressao']['omitidas']);
        $ccir = $f['papeis']['ccir'] ?? [];
        $cafir = $f['papeis']['cafir'] ?? [];
        $statusCar = Str::slug((string) data_get($mapa, 'imovel.situacao_car'));
        $conferencia = (array) data_get($f, 'conferencia.vendedores', []);
        $vendedores = (array) ($f['vendedores'] ?? []);

        $verificadas = [
            'dono' => $leitura && $conferencia !== []
                && array_diff(array_column($conferencia, 'resultado'), [ConferenciaVendedor::CONFERE]) === [],
            'onus' => $leitura && empty($f['recusados']),
            'ambiental' => $disponivel('embargos') && $disponivel('terras_indigenas') && $disponivel('ucs')
                && empty($temas['ucs']['omitidas']) && $disponivel('prodes') && $consultouAutorizacoes,
            'garantias' => $leitura && empty($f['recusados']) && $disponivel('credito') && empty($temas['credito']['operacoes_sem_detalhe'])
                && empty($temas['credito']['glebas_sem_detalhe']),
            'papeis' => in_array($statusCar, ['at', 'ativo'], true)
                && ($ccir['situacao'] ?? null) === 'localizado' && ($cafir['situacao'] ?? null) === 'localizado',
            'vendedor' => $this->cobriuVendedores($vendedores),
            'divisa' => $disponivel('cars') && $disponivel('sigef') && empty($temas['sigef']['omitidas']),
        ];

        $riscos = [
            ...$this->riscosAmbientais($temas, $consultouAutorizacoes),
            ...$this->trabalhoEscravo($vendedores),
            ...($leitura ? $this->cedulas((array) ($f['onus_vigentes'] ?? [])) : []),
        ];
        if ((int) data_get($temas, 'credito.a_vencer', 0) > 0) {
            $riscos[] = $this->risco('garantias', 'amarelo', 'Há crédito rural com vencimento em aberto no Sicor.', 'A base publica o vencimento da operação.', 'Peça ao banco a confirmação do saldo e das garantias.', 'Sicor');
        }
        if (in_array($statusCar, ['ca', 'cancelado', 'pe', 'pendente'], true)) {
            $situacao = in_array($statusCar, ['ca', 'cancelado'], true) ? 'cancelado' : 'pendente';
            $riscos[] = $this->risco('papeis', 'amarelo', 'O CAR está '.$situacao.'.', 'O cadastro ambiental precisa de atenção.', 'Peça ao vendedor o comprovante atualizado do CAR e a regularização do cadastro.', 'SICAR');
        }
        if ((int) data_get($temas, 'cars.total', 0) > 0) {
            $riscos[] = $this->risco('divisa', 'amarelo', 'Outro CAR aparece sobre a área.', 'Os limites declarados podem ter divergências.', 'Compare o CAR com o levantamento da área e confira os limites com os vizinhos.', 'SICAR');
        }

        $parcelas = (array) data_get($f, 'mapa.temas.sigef.itens', []);
        $outras = array_filter($parcelas, fn (array $p) => $this->outraParcela($p, (array) ($f['imovel'] ?? [])) === true);
        if ($outras !== []) {
            $riscos[] = $this->risco('divisa', 'amarelo', 'Outra parcela do SIGEF aparece sobre a área.', 'Há um limite certificado de outro registro a conferir.', 'Peça a um profissional para comparar as parcelas certificadas com a matrícula.', 'SIGEF', reset($outras)['codigo_parcela'] ?? null);
        } elseif (array_filter($parcelas, fn (array $p) => $this->outraParcela($p, (array) ($f['imovel'] ?? [])) === null) !== []) {
            $verificadas['divisa'] = false;
        }

        $achados = [
            ...$this->riscosMatricula($f),
            ...$riscos,
            ...$this->riscosVendedores($vendedores, (array) ($f['vendedores_cor'] ?? [])),
        ];
        usort($achados, fn ($a, $b) => ($b['cor'] === 'vermelho') <=> ($a['cor'] === 'vermelho'));
        $porPergunta = [];
        foreach ($achados as $achado) {
            $porPergunta[$achado['chave']] ??= $achado;
        }

        $notas = [
            'papeis' => ($ccir['informado'] ?? false) && ($cafir['informado'] ?? false) ? null : 'O CCIR ou o NIRF não foi informado.',
            'vendedor' => $this->notaDeDividas($vendedores),
        ];
        $pendencias = array_map(fn ($g) => $g + ['fazer' => $g['texto']], $base['gatilhos']);
        foreach ($riscos as $risco) {
            $pendencias[] = ['cor' => $risco['cor'], 'texto' => $risco['resposta'], 'fazer' => $risco['fazer']];
        }

        $perguntas = [];
        foreach (self::PERGUNTAS as $chave => [$pergunta, $verde, $fonte]) {
            $resposta = $porPergunta[$chave] ?? [
                'cor' => $verificadas[$chave] ? 'verde' : 'cinza',
                'resposta' => $verificadas[$chave] ? $verde : 'Ainda não deu para confirmar.',
                'significa' => $verificadas[$chave] ? null : 'Faltam dados para responder com segurança.',
                'fazer' => null,
                'fonte' => $fonte,
                'trecho' => null,
            ];
            if (isset($notas[$chave])) {
                $resposta['significa'] = trim(($resposta['significa'] ?? '').' '.$notas[$chave]);
            }
            if ($resposta['cor'] === 'cinza' && in_array($chave, self::CONFIRMACAO_NECESSARIA, true)) {
                $texto = 'Não deu para confirmar: '.$pergunta;
                $resposta['fazer'] = $texto;
                $pendencias[] = ['cor' => 'amarelo', 'texto' => $texto, 'fazer' => $texto];
            }
            $perguntas[] = ['chave' => $chave, 'pergunta' => $pergunta] + $resposta;
        }

        usort($pendencias, fn ($a, $b) => ($b['cor'] === 'vermelho') <=> ($a['cor'] === 'vermelho'));
        $cor = $pendencias[0]['cor'] ?? $base['cor'];

        return [
            'cor' => $cor,
            'gatilhos' => array_map(fn ($p) => ['cor' => $p['cor'], 'texto' => $p['texto']], $pendencias),
            'texto' => $cor === 'verde' ? $base['texto'] : null,
            'perguntas' => $perguntas,
            'antes_de_assinar' => array_column($pendencias, 'fazer'),
        ];
    }

    private function riscosMatricula(array $f): array
    {
        $riscos = [];
        foreach ((array) data_get($f, 'conferencia.vendedores', []) as $vendedor) {
            $nome = ($vendedor['nome'] ?? '') ?: 'O vendedor informado';
            if (($vendedor['resultado'] ?? null) === ConferenciaVendedor::NAO_CONFERE) {
                $riscos[] = $this->risco('dono', 'vermelho', $nome.' não confere com quem consta como dono.', 'Quem vende precisa comprovar que pode transferir a terra.', 'Confirme com o cartório quem pode assinar pela propriedade.', 'Matrícula');
            } elseif (($vendedor['resultado'] ?? null) === ConferenciaVendedor::NAO_VERIFICAVEL) {
                $riscos[] = $this->risco('dono', 'amarelo', 'Não foi possível conferir '.$nome.' na matrícula.', 'Ainda falta confirmar quem pode vender a terra.', 'Confirme com o cartório quem pode assinar pela propriedade.', 'Matrícula');
            }
        }
        foreach ((array) data_get($f, 'conferencia.nao_informados', []) as $dono) {
            $nome = ($dono['nome'] ?? '') ?: 'Um proprietário atual';
            $riscos[] = $this->risco('dono', 'amarelo', $nome.' consta como dono e não foi informado como vendedor.', 'A matrícula indica outra pessoa com direito sobre a propriedade.', 'Confirme com o cartório quem precisa assinar pela propriedade.', 'Matrícula');
        }

        foreach ((array) ($f['onus_vigentes'] ?? []) as $registro) {
            $tipo = $registro['tipo'] ?? '';
            $nome = LeituraMatricula::TIPOS_ONUS[$tipo] ?? $tipo;
            $trecho = $registro['trecho'] ?? $registro['ato'] ?? null;

            if (in_array($tipo, SemaforoImovel::ONUS_VERMELHO, true)) {
                $riscos[] = $this->risco('onus', 'vermelho', $nome.' em vigor na matrícula.', 'O registro pode impedir ou comprometer a transferência.', 'Confira no cartório o que precisa ser resolvido antes de pagar.', 'Matrícula', $trecho);
            } elseif (in_array($tipo, SemaforoImovel::ONUS_AMARELO, true)) {
                $riscos[] = $tipo === 'usufruto'
                    ? $this->risco('onus', 'amarelo', $nome.' em vigor na matrícula.', 'O registro pode afetar o uso da terra após a compra.', 'Confirme no cartório como o usufruto afeta a compra.', 'Matrícula', $trecho)
                    : $this->garantiaRegistrada($nome, $trecho);
            }
        }

        foreach ((array) ($f['alertas_leitura'] ?? []) as $alerta) {
            $cor = SemaforoImovel::ALERTAS_LEITURA[$alerta['codigo'] ?? ''] ?? null;
            if ($cor === 'vermelho') {
                $riscos[] = $this->risco('onus', $cor, (string) $alerta['texto'], 'A situação registrada pode comprometer a transferência.', 'Confirme no cartório o que precisa ser resolvido antes de assinar.', 'Matrícula');
            } elseif ($cor === 'amarelo') {
                $riscos[] = $this->risco('garantias', $cor, (string) $alerta['texto'], 'O registro da garantia pode afetar a venda.', 'Confirme com o credor e o cartório a situação da garantia.', 'Matrícula');
            }
        }

        return $riscos;
    }

    private function cedulas(array $onus): array
    {
        $riscos = [];
        foreach ($onus as $registro) {
            $tipo = $registro['tipo'] ?? '';
            if ($tipo === 'cedula' || ($tipo === 'outro' && preg_match('/c[eé]dula\s+(?:rural|de cr[eé]dito)/iu', ($registro['trecho'] ?? '').' '.($registro['observacao'] ?? '')))) {
                $riscos[] = $this->garantiaRegistrada('Cédula de crédito', $registro['trecho'] ?? $registro['ato'] ?? null);
            }
        }

        return $riscos;
    }

    private function garantiaRegistrada(string $nome, ?string $trecho): array
    {
        return $this->risco('garantias', 'amarelo', $nome.' em vigor na matrícula.', 'A terra pode estar vinculada a um financiamento.', 'Peça ao credor o saldo e as condições de liberação da garantia.', 'Matrícula', $trecho);
    }

    private function riscosAmbientais(array $temas, bool $consultouAutorizacoes): array
    {
        $riscos = [];
        if ((int) data_get($temas, 'embargos.total', 0) > 0) {
            $embargo = $temas['embargos']['feicoes'][0] ?? [];
            $riscos[] = $this->risco('ambiental', 'vermelho', 'Há embargo ambiental na área.', 'O uso da parte embargada pode estar restrito.', 'Confirme o embargo e as condições de liberação com o órgão ambiental.', $embargo['orgao'] ?? 'Ibama e ICMBio', $embargo['numero'] ?? null);
        }
        if ((int) data_get($temas, 'terras_indigenas.total', 0) > 0) {
            $riscos[] = $this->risco('ambiental', 'vermelho', 'O mapa indica sobreposição com terra indígena.', 'A situação da área precisa ser verificada na Funai.', 'Confira o limite oficial da terra indígena antes de negociar.', 'Funai', data_get($temas, 'terras_indigenas.feicoes.0.nome'));
        }
        foreach ($temas['ucs']['feicoes'] ?? [] as $uc) {
            $grupo = Str::slug((string) ($uc['grupo'] ?? ''));
            $categoria = Str::slug((string) ($uc['categoria'] ?? ''));
            if (in_array($grupo, ['pi', 'protecao-integral'], true)
                || preg_match('/^(estacao-ecologica|reserva-biologica|parque|monumento-natural|refugio-de-vida-silvestre)(-|$)/', $categoria) === 1) {
                $riscos[] = $this->risco('ambiental', 'vermelho', 'O mapa indica sobreposição com unidade de conservação de proteção integral.', 'A unidade tem regras próprias de uso.', 'Confirme o limite e as restrições com o gestor da unidade.', $uc['orgao'] ?? 'CNUC e ICMBio', $uc['nome'] ?? null);
                break;
            }
        }

        $anos = array_unique(array_merge(array_keys((array) data_get($temas, 'prodes.anos', [])), array_column((array) data_get($temas, 'prodes.feicoes', []), 'ano')));
        foreach ($anos as $ano) {
            // O PRODES anual só indica com segurança o período posterior ao marco a partir de 2009.
            if ($consultouAutorizacoes && (int) $ano >= 2009 && ! $this->temAutorizacao((int) $ano, $temas['supressao']['feicoes'] ?? [])) {
                $riscos[] = $this->risco('ambiental', 'amarelo', 'Há sinal de desmatamento após 22/07/2008 sem autorização identificada no mapa.', 'O recorte do PRODES aponta onde conferir a documentação ambiental.', 'Peça a autorização de supressão e confira as datas e a área com o órgão ambiental.', 'PRODES e SINAFLOR', (string) $ano);
                break;
            }
        }

        return $riscos;
    }

    private function temAutorizacao(int $ano, array $autorizacoes): bool
    {
        foreach ($autorizacoes as $autorizacao) {
            if (($autorizacao['do_proprio_car'] ?? null) === false && filled($autorizacao['car_autorizacao'] ?? null)) {
                continue;
            }
            $inicio = substr((string) ($autorizacao['validade_inicio'] ?? ''), 0, 4);
            $fim = substr((string) ($autorizacao['validade_fim'] ?? ''), 0, 4);
            if (($inicio === '' || (int) $inicio <= $ano) && ($fim === '' || (int) $fim >= $ano)) {
                return true;
            }
        }

        return false;
    }

    private function trabalhoEscravo(array $vendedores): array
    {
        $riscos = [];
        foreach ($vendedores as $vendedor) {
            if (($vendedor['linhas']['sit_trabalho_escravo']['situacao'] ?? null) === LeitorResultados::POSITIVA) {
                $nome = ($vendedor['nome'] ?? '') ?: 'O vendedor informado';
                $riscos[] = $this->risco('vendedor', 'vermelho', $nome.' consta na lista de trabalho escravo.', 'A lista oficial aponta uma ocorrência para quem vende.', 'Confirme a ocorrência no cadastro do Ministério do Trabalho antes de negociar.', 'Ministério do Trabalho e Emprego');
            }
        }

        return $riscos;
    }

    private function riscosVendedores(array $vendedores, array $cores): array
    {
        $riscos = [];
        foreach ($vendedores as $vendedor) {
            $nome = ($vendedor['nome'] ?? '') ?: 'O vendedor informado';
            $linhas = $vendedor['linhas'] ?? [];
            foreach (['processos' => 'Processo', 'protesto' => 'Protesto'] as $grupo => $rotulo) {
                foreach ($linhas as $linha) {
                    if ($linha['grupo'] === $grupo && $linha['situacao'] === LeitorResultados::POSITIVA) {
                        $riscos[] = $this->risco('vendedor', 'amarelo', $rotulo.' encontrado para '.$nome.'.', 'Vale entender se a cobrança ou o processo pode afetar a compra.', $grupo === 'processos' ? 'Peça os detalhes do processo de '.$nome.' e confira o risco para a compra.' : 'Peça a situação do protesto de '.$nome.' e o comprovante de baixa, se houver.', $linha['rotulo']);
                        break;
                    }
                }
            }
        }

        foreach ($cores as $vendedor) {
            $cor = $vendedor['cor'] ?? null;
            if (in_array($cor, ['amarelo', 'vermelho'], true)) {
                $nome = ($vendedor['nome'] ?? '') ?: 'O vendedor informado';
                $riscos[] = $this->risco('vendedor', $cor, 'As certidões e os processos de '.$nome.' apontam '.($cor === 'vermelho' ? 'risco grave.' : 'pontos de atenção.'), 'Os resultados podem afetar a compra.', 'Confira as certidões e os processos com quem vende antes de assinar.', 'Tribunais, cartórios de protesto e bases oficiais');
            }
        }

        return $riscos;
    }

    private function cobriuVendedores(array $vendedores): bool
    {
        if ($vendedores === []) {
            return false;
        }

        foreach ($vendedores as $vendedor) {
            $linhas = $vendedor['linhas'] ?? [];
            $grupos = array_column($linhas, 'grupo');
            if (array_diff(ComposicaoImovel::VENDEDOR_TERRA, array_keys($linhas)) !== []
                || array_diff(['processos', 'protesto'], $grupos) !== []
                || collect($linhas)->contains(fn ($linha) => $this->linhaRelevante($linha)
                    && $linha['situacao'] !== LeitorResultados::NEGATIVA)) {
                return false;
            }
        }

        return true;
    }

    private function notaDeDividas(array $vendedores): ?string
    {
        $fontes = [];
        foreach ($vendedores as $vendedor) {
            foreach ($vendedor['linhas'] ?? [] as $linha) {
                if ($linha['situacao'] === LeitorResultados::POSITIVA
                    && (LeitorResultados::temaDe($linha['grupo']) === 'dividas' || ($linha['chave'] ?? null) === 'ibama_debitos')) {
                    $fontes[] = $linha['rotulo'];
                }
            }
        }

        return $fontes === [] ? null : 'Há apontamentos de dívida nas fontes '.implode(', ', array_unique($fontes)).'. Confira os detalhes de quem vende.';
    }

    private function linhaRelevante(array $linha): bool
    {
        return in_array(LeitorResultados::temaDe($linha['grupo']), ['processos', 'protestos', 'dividas', 'certidoes', 'sancoes'], true)
            || in_array($linha['chave'] ?? null, ComposicaoImovel::VENDEDOR_TERRA, true);
    }

    /** A matrícula só identifica o mesmo registro quando o cartório também confere. */
    private function outraParcela(array $parcela, array $imovel): ?bool
    {
        $numero = fn ($valor) => ltrim(preg_replace('/\D/', '', (string) $valor) ?? '', '0');
        $matricula = $numero($parcela['matricula'] ?? null);
        $cartorio = $parcela['cartorio'] ?? [];
        if ($matricula === '' || empty($cartorio['cartorio'])) {
            return null;
        }

        return $matricula !== $numero($imovel['matricula'] ?? null)
            || (int) $cartorio['cartorio'] !== (int) ($imovel['cartorio'] ?? 0)
            || $cartorio['uf'] !== ($imovel['uf'] ?? null)
            || Str::slug($cartorio['cidade']) !== Str::slug((string) ($imovel['municipio'] ?? ''));
    }

    private function risco(string $chave, string $cor, string $resposta, string $significa, string $fazer, string $fonte, mixed $trecho = null): array
    {
        return compact('chave', 'cor', 'resposta', 'significa', 'fazer', 'fonte') + ['trecho' => $trecho === null ? null : (string) $trecho];
    }
}
