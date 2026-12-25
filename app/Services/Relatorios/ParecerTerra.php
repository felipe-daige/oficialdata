<?php

namespace App\Services\Relatorios;

use App\Services\Cartorio\LeituraMatricula;
use Illuminate\Support\Str;

/** Aplica a régua rural e reúne as respostas e os próximos passos a partir das mesmas evidências. */
final class ParecerTerra
{
    private const PERGUNTAS = [
        'dono' => ['Quem vende é o dono da terra?', 'Quem vende confere com a matrícula.', 'Matrícula'],
        'onus' => ['A terra tem ônus ou bloqueio?', 'A leitura não apontou os ônus pesquisados.', 'Matrícula'],
        'ambiental' => ['Tem problema ambiental?', 'O mapa não mostrou os riscos ambientais verificados.', 'Ibama, ICMBio, Funai, CNUC, PRODES e SINAFLOR'],
        'garantias' => ['A terra já garante algum empréstimo?', 'Não encontramos as garantias pesquisadas nem crédito rural a vencer.', 'Matrícula e Sicor'],
        'papeis' => ['Os papéis do imóvel estão em dia?', 'O CAR está ativo e os papéis informados foram localizados.', 'SICAR, Incra e Receita Federal'],
        'vendedor' => ['O vendedor tem dívidas ou processos?', 'As fontes consultadas não mostraram ocorrências relevantes para a compra.', 'Tribunais, cartórios de protesto e bases oficiais'],
        'divisa' => ['Algum vizinho disputa a divisa?', 'O mapa não mostrou outro cadastro sobre a área.', 'SICAR e SIGEF'],
    ];

    public function avaliar(array $f): array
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
            ...($leitura ? $this->riscosMatricula($conferencia, (array) ($f['onus_vigentes'] ?? [])) : []),
            ...$this->riscosAmbientais($temas, $consultouAutorizacoes),
            ...$this->riscosVendedores($vendedores),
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

        usort($riscos, fn ($a, $b) => ($b['cor'] === 'vermelho') <=> ($a['cor'] === 'vermelho'));
        $porPergunta = [];
        foreach ($riscos as $risco) {
            $porPergunta[$risco['chave']] ??= $risco;
            if ($risco['chave'] === 'garantias' && $risco['fonte'] === 'Matrícula') {
                $porPergunta['onus'] ??= $risco;
            }
        }

        $notas = [
            'dono' => empty($f['conferencia']['nao_informados']) ? null : 'A matrícula também lista outros proprietários. Confira quem precisa assinar.',
            'papeis' => ($ccir['informado'] ?? false) && ($cafir['informado'] ?? false) ? null : 'O CCIR ou o NIRF não foi informado.',
            'vendedor' => $this->notaDeDividas($vendedores),
        ];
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
            $perguntas[] = ['chave' => $chave, 'pergunta' => $pergunta] + $resposta;
        }

        return [
            'cor' => $riscos[0]['cor'] ?? 'verde',
            'gatilhos' => array_map(fn ($r) => ['cor' => $r['cor'], 'texto' => $r['resposta']], $riscos),
            'texto' => $riscos === [] ? 'Os dados que conseguimos verificar não mostraram as pendências pesquisadas. Confira as respostas e os dados que faltam.' : null,
            'perguntas' => $perguntas,
            'antes_de_assinar' => array_column($riscos, 'fazer'),
        ];
    }

    private function riscosMatricula(array $conferencia, array $onus): array
    {
        $riscos = [];
        foreach ($conferencia as $vendedor) {
            if (($vendedor['resultado'] ?? null) === ConferenciaVendedor::NAO_CONFERE) {
                $riscos[] = $this->risco('dono', 'vermelho', (($vendedor['nome'] ?? '') ?: 'O vendedor informado').' não confere com quem consta como dono.', 'Quem vende precisa comprovar que pode transferir a terra.', 'Confirme com o cartório quem pode assinar pela propriedade.', 'Matrícula');
            }
        }

        foreach ($onus as $registro) {
            $tipo = $registro['tipo'] ?? '';
            $cedula = $tipo === 'cedula' || ($tipo === 'outro' && preg_match('/c[eé]dula\s+(?:rural|de cr[eé]dito)/iu', ($registro['trecho'] ?? '').' '.($registro['observacao'] ?? '')));
            $trecho = $registro['trecho'] ?? $registro['ato'] ?? null;
            if (in_array($tipo, ['indisponibilidade', 'penhora'], true)) {
                $nome = LeituraMatricula::TIPOS_ONUS[$tipo];
                $riscos[] = $this->risco('onus', 'vermelho', $nome.' registrada na matrícula.', 'O registro pode impedir ou comprometer a transferência.', 'Peça a baixa de '.mb_strtolower($nome).' no cartório antes de pagar.', 'Matrícula', $trecho);
            } elseif ($tipo === 'hipoteca' || $cedula) {
                $nome = $tipo === 'hipoteca' ? 'Hipoteca' : 'Cédula de crédito';
                $riscos[] = $this->risco('garantias', 'amarelo', $nome.' registrada na matrícula.', 'A terra pode estar vinculada a um financiamento.', 'Peça ao credor o saldo e as condições de liberação da garantia.', 'Matrícula', $trecho);
            }
        }

        return $riscos;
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

    private function riscosVendedores(array $vendedores): array
    {
        $riscos = [];
        foreach ($vendedores as $vendedor) {
            $nome = ($vendedor['nome'] ?? '') ?: 'O vendedor informado';
            $linhas = $vendedor['linhas'] ?? [];
            if (($linhas['sit_trabalho_escravo']['situacao'] ?? null) === LeitorResultados::POSITIVA) {
                $riscos[] = $this->risco('vendedor', 'vermelho', $nome.' consta na lista de trabalho escravo.', 'A lista oficial aponta uma ocorrência para quem vende.', 'Confirme a ocorrência no cadastro do Ministério do Trabalho antes de negociar.', 'Ministério do Trabalho e Emprego');
            }
            foreach (['processos' => 'Processo', 'protesto' => 'Protesto'] as $grupo => $rotulo) {
                foreach ($linhas as $linha) {
                    if ($linha['grupo'] === $grupo && $linha['situacao'] === LeitorResultados::POSITIVA) {
                        $riscos[] = $this->risco('vendedor', 'amarelo', $rotulo.' encontrado para '.$nome.'.', 'Vale entender se a cobrança ou o processo pode afetar a compra.', $grupo === 'processos' ? 'Peça os detalhes do processo de '.$nome.' e confira o risco para a compra.' : 'Peça a situação do protesto de '.$nome.' e o comprovante de baixa, se houver.', $linha['rotulo']);
                        break;
                    }
                }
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
        if ($matricula === '') {
            return null;
        }
        if ($matricula !== $numero($imovel['matricula'] ?? null)) {
            return true;
        }
        $cartorio = $parcela['cartorio'] ?? [];
        if (empty($cartorio['cartorio'])) {
            return null;
        }

        return (int) $cartorio['cartorio'] !== (int) ($imovel['cartorio'] ?? 0)
            || $cartorio['uf'] !== ($imovel['uf'] ?? null)
            || Str::slug($cartorio['cidade']) !== Str::slug((string) ($imovel['municipio'] ?? ''));
    }

    private function risco(string $chave, string $cor, string $resposta, string $significa, string $fazer, string $fonte, mixed $trecho = null): array
    {
        return compact('chave', 'cor', 'resposta', 'significa', 'fazer', 'fonte') + ['trecho' => $trecho === null ? null : (string) $trecho];
    }
}
