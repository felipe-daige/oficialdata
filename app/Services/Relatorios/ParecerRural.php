<?php

namespace App\Services\Relatorios;

use App\Services\Cartorio\LeituraMatricula;
use App\Services\Consultas\Providers\SicarWfsProvider;
use App\Support\Documento;
use Illuminate\Support\Str;

/** Aplica a régua rural e reúne as respostas e os próximos passos a partir das mesmas evidências. */
final class ParecerRural
{
    private const PERGUNTAS_TERRA = [
        'dono' => ['Quem vende é o dono da terra?', 'Quem vende confere com a matrícula.', 'Matrícula'],
        'onus' => ['A terra tem ônus ou bloqueio?', 'A leitura não apontou bloqueio nem usufruto.', 'Matrícula'],
        'ambiental' => ['Tem problema ambiental?', 'O mapa não mostrou os riscos ambientais verificados.', 'Ibama, ICMBio, Funai, CNUC, PRODES e SINAFLOR'],
        'garantias' => ['A terra já garante algum empréstimo?', 'Não encontramos as garantias pesquisadas nem crédito rural a vencer.', 'Matrícula e Sicor'],
        'papeis' => ['Os papéis do imóvel estão em dia?', 'O CAR está ativo e os papéis informados foram localizados.', 'SICAR, Incra e Receita Federal'],
        'vendedor' => ['O vendedor tem dívidas ou processos?', 'As fontes consultadas não mostraram ocorrências relevantes para a compra.', 'Tribunais, cartórios de protesto e bases oficiais'],
        'divisa' => ['Algum vizinho disputa a divisa?', 'O mapa não mostrou outro cadastro sobre a área.', 'SICAR e SIGEF'],
    ];

    private const PERGUNTAS_ARRENDAR = [
        'dono' => ['Quem arrenda é o dono ou tem direito sobre a terra?', 'Encontramos quem arrenda nas bases consultadas.', 'Matrícula, vínculos do CAR e CCIR'],
        'bloqueio' => ['Algum embargo ou área protegida pode parar a lavoura?', 'O mapa não apontou embargo ou sobreposição com área protegida nas camadas verificadas.', 'Ibama, ICMBio, Funai e CNUC'],
        'car' => ['O CAR está ativo?', 'O CAR está ativo na base consultada.', 'SICAR'],
        'onus' => ['Alguma penhora ou bloqueio pode levar a terra a leilão durante o contrato?', 'A matrícula lida não apontou penhora ou bloqueio vigente.', 'Matrícula'],
        'processos' => ['O dono tem processo que ameace a posse?', 'As consultas de processos e protestos não apontaram ocorrências.', 'Tribunais e cartórios de protesto'],
        'divisa' => ['Algum vizinho disputa a divisa?', 'O mapa não mostrou outro cadastro sobre a área.', 'SICAR e SIGEF'],
    ];

    private const PERGUNTAS_GARANTIA = [
        'dono' => ['Quem oferece a terra como garantia é o dono?', 'Quem oferece a terra confere com os proprietários da matrícula.', 'Matrícula'],
        'onus' => ['A matrícula já tem hipoteca, alienação fiduciária ou cédula registrada?', 'A matrícula lida não apontou hipoteca, alienação fiduciária ou cédula vigente.', 'Matrícula'],
        'outra_cpr' => ['A terra já foi dada em outra CPR?', 'A consulta não apontou CPR em aberto vinculada a este imóvel.', 'Consulta de CPR'],
        'impedimentos' => ['Há impedimento do Manual de Crédito Rural: embargo, terra indígena, unidade de conservação, trabalho escravo ou CAR cancelado?', 'As bases consultadas não apontaram esses impedimentos.', 'Ibama, ICMBio, Funai, CNUC, SICAR e Ministério do Trabalho e Emprego'],
        'indisponibilidade' => ['Há indisponibilidade ou penhora na matrícula?', 'A matrícula lida não apontou indisponibilidade ou penhora vigente.', 'Matrícula'],
        'ccir' => ['O CCIR está emitido e quitado?', 'O Incra emitiu o CCIR e confirmou a quitação.', 'Incra'],
    ];

    public function avaliar(array $f, array $base): array
    {
        return match ($f['modo']) {
            'arrendar' => $this->arrendar($f, $base),
            'garantia' => $this->garantia($f, $base),
            default => $this->terra($f, $base),
        };
    }

    private function terra(array $f, array $base): array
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
        [$verificadas['divisa'], $divisa] = $this->divisa($f, $temas, $verificadas['divisa']);
        array_push($riscos, ...$divisa);

        $achados = [
            ...$this->riscosMatricula($f),
            ...$riscos,
            ...$this->riscosVendedores($vendedores, (array) ($f['vendedores_cor'] ?? [])),
        ];
        $notas = [
            'papeis' => ($ccir['informado'] ?? false) && ($cafir['informado'] ?? false) ? null : 'O CCIR ou o NIRF não foi informado.',
            'vendedor' => $this->notaDeDividas($vendedores),
        ];

        return $this->concluir($base, self::PERGUNTAS_TERRA, $verificadas,
            ['dono', 'onus', 'ambiental', 'garantias', 'vendedor'], $achados, $riscos, $notas);
    }

    private function divisa(array $f, array $temas, bool $confirmada): array
    {
        $riscos = [];
        if ((int) data_get($temas, 'cars.total', 0) > 0) {
            $riscos[] = $this->risco('divisa', 'amarelo', 'Outro CAR aparece sobre a área.', 'Os limites declarados podem ter divergências.', 'Compare o CAR com o levantamento da área e confira os limites com os vizinhos.', 'SICAR');
        }

        $parcelas = (array) data_get($f, 'mapa.temas.sigef.itens', []);
        $outras = array_filter($parcelas, fn (array $p) => $this->outraParcela($p, (array) ($f['imovel'] ?? [])) === true);
        if ($outras !== []) {
            $riscos[] = $this->risco('divisa', 'amarelo', 'Outra parcela do SIGEF aparece sobre a área.', 'Há um limite certificado de outro registro a conferir.', 'Peça a um profissional para comparar as parcelas certificadas com a matrícula.', 'SIGEF', reset($outras)['codigo_parcela'] ?? null);
        } elseif (array_filter($parcelas, fn (array $p) => $this->outraParcela($p, (array) ($f['imovel'] ?? [])) === null) !== []) {
            $confirmada = false;
        }

        return [$confirmada, $riscos];
    }

    private function concluir(array $base, array $definicoes, array $verificadas, array $essenciais, array $achados, array $riscos,
        array $notas = [], array $acoes = []): array
    {
        usort($achados, fn ($a, $b) => ($b['cor'] === 'vermelho') <=> ($a['cor'] === 'vermelho'));
        $porPergunta = [];
        foreach ($achados as $achado) {
            $porPergunta[$achado['chave']] ??= $achado;
        }
        $pendencias = array_map(fn ($g) => $g + ['fazer' => $g['texto']], $base['gatilhos']);
        foreach ($riscos as $risco) {
            $pendencias[] = ['cor' => $risco['cor'], 'texto' => $risco['resposta'], 'fazer' => $risco['fazer']];
        }

        $perguntas = [];
        foreach ($definicoes as $chave => [$pergunta, $verde, $fonte]) {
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
            if ($resposta['cor'] === 'cinza' && in_array($chave, $essenciais, true)) {
                $texto = 'Não deu para confirmar: '.$pergunta;
                $resposta['fazer'] = $texto;
                $pendencias[] = ['cor' => 'amarelo', 'texto' => $texto, 'fazer' => $texto];
            }
            $perguntas[] = ['chave' => $chave, 'pergunta' => $pergunta] + $resposta;
        }

        usort($pendencias, fn ($a, $b) => ($b['cor'] === 'vermelho') <=> ($a['cor'] === 'vermelho'));
        if ($definicoes !== self::PERGUNTAS_TERRA) {
            $pendencias = array_values(array_intersect_key($pendencias, array_unique(array_column($pendencias, 'texto'))));
        }
        $cor = $pendencias[0]['cor'] ?? $base['cor'];

        return [
            'cor' => $cor,
            'gatilhos' => array_map(fn ($p) => ['cor' => $p['cor'], 'texto' => $p['texto']], $pendencias),
            'texto' => $cor === 'verde' ? $base['texto'] : null,
            'perguntas' => $perguntas,
            'antes_de_assinar' => [...array_column($pendencias, 'fazer'), ...$acoes],
        ];
    }

    private function arrendar(array $f, array $base): array
    {
        $temas = (array) data_get($f, 'mapa_bruto.temas', []);
        $car = $this->situacaoCar($f);
        $proprietarios = (array) ($f['vendedores'] ?? []);
        [$donoConfirmado, $titularidade] = $this->donoArrendamento($f);
        [$divisaConfirmada, $divisas] = $this->divisa($f, $temas, $this->cobriuMapa($temas, ['cars', 'sigef']));
        [$processosConfirmados, $processos, $processosSemGatilho] = $this->processosArrendamento($proprietarios);

        $riscos = [...$this->riscosAmbientais($temas, false, 'bloqueio'), ...$divisas];
        if (in_array($car, ['ca', 'cancelado', 'pe', 'pendente', 'su', 'suspenso'], true)) {
            $situacao = match ($car) {
                'ca', 'cancelado' => 'cancelado',
                'pe', 'pendente' => 'pendente',
                default => 'suspenso',
            };
            $riscos[] = $this->risco('car', 'amarelo', 'O CAR está '.$situacao.'.', 'O cadastro ambiental precisa de atenção.', 'Peça o comprovante atualizado e confira a regularização do CAR.', 'SICAR');
        }

        $onus = $this->constricoes((array) ($f['onus_vigentes'] ?? []), 'onus', ['penhora', 'arresto', 'sequestro', 'indisponibilidade', 'inalienabilidade']);
        $verificadas = [
            'dono' => $donoConfirmado,
            'bloqueio' => $this->cobriuMapa($temas, ['embargos', 'terras_indigenas', 'ucs']),
            'car' => in_array($car, ['at', 'ativo'], true),
            'onus' => $this->leituraCompleta($f),
            'processos' => $processosConfirmados,
            'divisa' => $divisaConfirmada,
        ];
        $essenciais = array_keys($verificadas);
        if (! ($f['vinculos_registrados'] ?? false)) {
            $essenciais = array_diff($essenciais, ['dono']);
        }

        // Divergência na matrícula e constrição já entram no semáforo de compra.
        $riscosNovos = [...$riscos, ...array_filter($titularidade, fn ($r) => $r['fonte'] !== 'Matrícula' && $r['cor'] !== 'verde'), ...$processosSemGatilho];

        return $this->concluir($base, self::PERGUNTAS_ARRENDAR, $verificadas, $essenciais,
            [...$titularidade, ...$onus, ...$riscos, ...$processos], $riscosNovos);
    }

    private function garantia(array $f, array $base): array
    {
        $temas = (array) data_get($f, 'mapa_bruto.temas', []);
        $car = $this->situacaoCar($f);
        $proprietarios = (array) ($f['vendedores'] ?? []);
        $onus = (array) ($f['onus_vigentes'] ?? []);
        $ccir = (array) ($f['ccir_resultado'] ?? []);
        $leitura = $this->leituraCompleta($f);
        $carNaoCancelado = in_array($car, ['at', 'ativo', 'pe', 'pendente', 'su', 'suspenso'], true);

        $cobriuPessoas = $proprietarios !== [];
        $riscos = [
            ...$this->riscosAmbientais($temas, false, 'impedimentos'),
            ...$this->trabalhoEscravo($proprietarios, 'impedimentos'),
        ];
        if (in_array($car, ['ca', 'cancelado'], true)) {
            $riscos[] = $this->risco('impedimentos', 'vermelho', 'O CAR está cancelado.', 'O cancelamento aparece na base ambiental consultada.', 'Confira a situação e a regularização do CAR no órgão ambiental.', 'SICAR');
        }

        foreach ($proprietarios as $pessoa) {
            $ambiental = $pessoa['ambiental'] ?? [];
            $cobriuPessoas = $cobriuPessoas && ($pessoa['linhas']['sit_trabalho_escravo']['situacao'] ?? null) === LeitorResultados::NEGATIVA
                && ($ambiental['status_consulta'] ?? null) === 'SUCESSO' && empty($ambiental['parcial']);
            if ((int) data_get($ambiental, 'resumo.embargos', 0) > 0 && (int) data_get($temas, 'embargos.total', 0) === 0) {
                $riscos[] = $this->risco('impedimentos', 'amarelo', 'Há embargo ambiental associado a '.($pessoa['nome'] ?: 'um proprietário').'.',
                    'A consulta por documento não confirma que o embargo atinge esta terra.', 'Confira com o órgão ambiental a área do embargo.', 'Ibama e ICMBio');
            }
        }

        [$cprConfirmada, $cpr] = $this->cpr($proprietarios, (array) ($f['imovel'] ?? []), (string) ($f['car'] ?? ''));
        [$ccirQuitado, $pendenciaCcir] = $this->quitacaoCcir($ccir);
        $cedulas = $this->cedulas($onus, 'onus');
        $garantias = array_map(fn ($o) => $this->garantiaRegistrada(LeituraMatricula::TIPOS_ONUS[$o['tipo']], $o['trecho'] ?? $o['ato'] ?? null, 'onus'),
            array_values(array_filter($onus, fn ($o) => in_array($o['tipo'] ?? null, ['hipoteca', 'alienacao_fiduciaria'], true))));
        $titularidade = array_filter($this->riscosMatricula($f), fn ($r) => $r['chave'] === 'dono');
        $conferencia = (array) data_get($f, 'conferencia.vendedores', []);
        $verificadas = [
            'dono' => $leitura && $conferencia !== [] && array_diff(array_column($conferencia, 'resultado'), [ConferenciaVendedor::CONFERE]) === [],
            'onus' => $leitura,
            'outra_cpr' => $cprConfirmada,
            'impedimentos' => $carNaoCancelado && $cobriuPessoas && $this->cobriuMapa($temas, ['embargos', 'terras_indigenas', 'ucs']),
            'indisponibilidade' => $leitura,
            'ccir' => $ccirQuitado,
        ];
        $essenciais = array_keys($verificadas);
        if (! ($f['cpr_registrada'] ?? false)) {
            $essenciais = array_diff($essenciais, ['outra_cpr']);
        }
        if (! ($f['papeis']['ccir']['informado'] ?? false)) {
            $essenciais = array_diff($essenciais, ['ccir']);
        }

        $acoes = [];
        foreach ($ccir['matriculas'] ?? [] as $registro) {
            if ($this->mesmaMatricula($registro, $f['imovel'] ?? []) === false) {
                $acoes[] = 'O CCIR cita outras matrículas: confira se a garantia cobre todas';
                break;
            }
        }
        $riscos = [...$riscos, ...$cedulas, ...$cpr, ...$pendenciaCcir];

        return $this->concluir($base, self::PERGUNTAS_GARANTIA, $verificadas, $essenciais,
            [...$titularidade, ...$garantias, ...$this->constricoes($onus, 'indisponibilidade', ['indisponibilidade', 'penhora']), ...$riscos],
            $riscos, acoes: $acoes);
    }

    private function donoArrendamento(array $f): array
    {
        $conferencia = (array) data_get($f, 'conferencia.vendedores', []);
        $vinculos = (array) ($f['vinculos'] ?? []);
        $ccir = (array) ($f['ccir_resultado'] ?? []);
        $verificou = $conferencia !== [];
        $riscos = [];
        $fontes = [];
        foreach ($conferencia as $i => $proprietario) {
            $resultado = $proprietario['resultado'] ?? null;
            $documento = Documento::normalizar((string) ($proprietario['documento'] ?? ''));
            $tipos = [];
            foreach ($vinculos as $vinculo) {
                if ($documento !== '' && Documento::normalizar((string) ($vinculo['documento'] ?? '')) === $documento) {
                    $tipos[] = Str::slug((string) ($vinculo['tipo'] ?? ''));
                }
            }
            $condicaoCcir = $this->condicaoNoCcir($proprietario, $ccir);
            $limitados = ['condomino', 'condomina', 'operador', 'operadora'];
            $restrito = array_intersect($limitados, [...$tipos, $condicaoCcir]) !== [];
            $recusado = $i === 0 && ($ccir['divergente'] ?? false);
            $nome = ($proprietario['nome'] ?? '') ?: 'O proprietário informado';

            if ($recusado) {
                $riscos[] = $this->risco('dono', 'amarelo', 'O Incra recusou o titular informado por dados divergentes.', 'O cadastro precisa ser conferido.', 'Confira o titular e o código do imóvel com o Incra.', 'Incra');
            } elseif ($resultado === ConferenciaVendedor::CONFERE) {
                $fontes[] = 'Matrícula';
            } elseif (array_intersect(['proprietario-atual', 'proprietaria-atual'], $tipos) !== []) {
                $fontes[] = 'Vínculos do CAR';
            } elseif ($resultado !== ConferenciaVendedor::NAO_CONFERE && $condicaoCcir !== null && ! $restrito) {
                $fontes[] = 'CCIR';
            } elseif ($restrito) {
                $riscos[] = $this->risco('dono', 'amarelo', $nome.' aparece apenas como condômino ou operador.', 'O vínculo indica participação ou uso da terra.', 'Peça o documento que comprova o direito de ceder a terra em arrendamento.', 'Cadastro rural');
            } elseif ($resultado === ConferenciaVendedor::NAO_CONFERE) {
                $riscos[] = $this->risco('dono', 'vermelho', $nome.' não confere com quem consta como dono.', 'A matrícula identifica outro proprietário.', 'Peça ao cartório a confirmação de quem pode assinar pelo imóvel.', 'Matrícula');
            } else {
                $verificou = false;
            }
        }

        if ($verificou && $riscos === []) {
            $riscos[] = $this->risco('dono', 'verde', self::PERGUNTAS_ARRENDAR['dono'][1],
                in_array('CCIR', $fontes, true) ? 'O CCIR identifica um titular cadastral. Confirme o direito de arrendar na matrícula.' : null,
                null, implode(', ', array_unique($fontes)));
        }

        return [$verificou, $riscos];
    }

    private function condicaoNoCcir(array $pessoa, array $ccir): ?string
    {
        foreach ($ccir['titulares'] ?? [] as $titular) {
            $doc = Documento::normalizar((string) ($titular['cpf_cnpj'] ?? ''));
            $nome = ConferenciaVendedor::normalizarNome((string) ($titular['nome'] ?? ''));
            // Quando o Incra traz documento, ele prevalece sobre o nome.
            $confere = Documento::valido($doc)
                ? $doc === Documento::normalizar((string) ($pessoa['documento'] ?? ''))
                : $nome !== '' && $nome === ConferenciaVendedor::normalizarNome((string) ($pessoa['nome'] ?? ''));
            if ($confere) {
                return Str::slug((string) ($titular['condicao'] ?? ''));
            }
        }

        return null;
    }

    private function processosArrendamento(array $pessoas): array
    {
        $confirmados = $pessoas !== [];
        $achados = $novos = [];
        foreach ($pessoas as $pessoa) {
            $linhas = array_filter((array) ($pessoa['linhas'] ?? []), fn ($l) => in_array($l['grupo'], ['processos', 'protesto'], true));
            $confirmados = $confirmados && array_diff(['processos', 'protesto'], array_column($linhas, 'grupo')) === []
                && array_diff(array_column($linhas, 'situacao'), [LeitorResultados::NEGATIVA]) === [];
            $positivas = array_filter($linhas, fn ($l) => $l['situacao'] === LeitorResultados::POSITIVA);
            if ($positivas !== []) {
                $cor = $pessoa['semaforo']['cor'] ?? null;
                $nome = ($pessoa['nome'] ?? '') ?: 'o proprietário informado';
                $risco = $this->risco('processos', $cor === 'vermelho' ? 'vermelho' : 'amarelo',
                    'As consultas encontraram processo ou protesto para '.$nome.'.', 'A ocorrência precisa ser conferida para avaliar o risco à posse.',
                    'Confira o processo ou protesto e sua situação antes de assinar.', implode(', ', array_unique(array_column($positivas, 'rotulo'))));
                $achados[] = $risco;
                if (! in_array($cor, ['amarelo', 'vermelho'], true)) {
                    $novos[] = $risco;
                }
            }
        }

        return [$confirmados, $achados, $novos];
    }

    private function cpr(array $pessoas, array $imovel, string $car): array
    {
        $confirmada = $pessoas !== [];
        $riscos = [];
        foreach ($pessoas as $pessoa) {
            $cedulas = $pessoa['cpr']['cedulas'] ?? null;
            if (($pessoa['cpr']['status_consulta'] ?? null) !== 'SUCESSO' || ! is_array($cedulas) || ! array_is_list($cedulas)) {
                $confirmada = false;

                continue;
            }
            foreach ($cedulas as $cedula) {
                if (! is_array($cedula)) {
                    $confirmada = false;

                    continue;
                }
                $situacao = Str::slug((string) ($cedula['situacao'] ?? ''));
                if (in_array($situacao, ['quitada', 'liquidada', 'cancelada', 'baixada', 'encerrada'], true)) {
                    continue;
                }
                if (! in_array($situacao, ['aberta', 'em-aberto', 'ativa', 'vigente', 'a-vencer', 'vencida', 'pendente'], true)) {
                    $confirmada = false;

                    continue;
                }
                $bem = (array) ($cedula['imovel'] ?? []);
                $matricula = $this->mesmaMatricula($bem, $imovel);
                $carDaCedula = SicarWfsProvider::normalizarCar((string) ($bem['car'] ?? ''));
                if (strlen((string) $carDaCedula) !== 43) {
                    $carDaCedula = null;
                }
                $cartorio = $bem['cartorio'] ?? null;
                $numeroCartorio = is_array($cartorio) ? ($cartorio['cartorio'] ?? null) : $cartorio;
                if ($matricula === true || ($carDaCedula !== null && $carDaCedula === $car)) {
                    $riscos[] = $this->risco('outra_cpr', 'vermelho', 'Uma CPR em aberto cita este imóvel.', 'A terra pode já garantir uma obrigação em aberto.',
                        'Peça a cédula e confirme com o credor a garantia e as condições de baixa.', 'Consulta de CPR', $cedula['numero'] ?? null);
                } elseif ($carDaCedula === null && (empty($bem['matricula']) || ! is_numeric($numeroCartorio))) {
                    $riscos[] = $this->risco('outra_cpr', 'amarelo', 'Há CPR em aberto do proprietário sem imóvel identificado.', 'Faltam dados para saber se a CPR afeta esta terra.',
                        'Peça a cédula e confira quais imóveis estão vinculados.', 'Consulta de CPR', $cedula['numero'] ?? null);
                }
            }
        }

        return [$confirmada, $riscos];
    }

    private function quitacaoCcir(array $ccir): array
    {
        if ($ccir['divergente'] ?? false) {
            return [false, [$this->risco('ccir', 'amarelo', 'O Incra recusou o titular informado por dados divergentes.',
                'A emissão e o pagamento ficaram sem confirmação.', 'Confira o titular e o código do imóvel com o Incra.', 'Incra')]];
        }
        if (! ($ccir['encontrado'] ?? false)) {
            return [false, []];
        }
        $situacao = Str::slug((string) (($ccir['situacao_pagamento'] ?? '') ?: ($ccir['situacao_ccir'] ?? '')));
        if (in_array($situacao, ['quitado', 'quitada', 'ccir-quitado'], true)) {
            return [true, []];
        }

        return [false, [$this->risco('ccir', 'amarelo', 'O CCIR foi emitido sem quitação confirmada.',
            'O certificado precisa estar acompanhado da confirmação do pagamento.', 'Confira a taxa e peça o CCIR quitado.', 'Incra')]];
    }

    private function constricoes(array $onus, string $chave, array $tipos): array
    {
        $riscos = [];
        foreach ($onus as $o) {
            if (in_array($o['tipo'] ?? null, $tipos, true)) {
                $nome = LeituraMatricula::TIPOS_ONUS[$o['tipo']];
                $riscos[] = $this->risco($chave, 'vermelho', $nome.' em vigor na matrícula.',
                    'O registro pode restringir o uso da terra ou levar a uma execução.', 'Confira no cartório a situação do registro e as condições de baixa.',
                    'Matrícula', $o['trecho'] ?? $o['ato'] ?? null);
            }
        }

        return $riscos;
    }

    private function situacaoCar(array $f): string
    {
        return Str::slug((string) data_get($f, 'mapa_bruto.imovel.situacao_car'));
    }

    private function leituraCompleta(array $f): bool
    {
        return ($f['leitura_status'] ?? null) === LeituraMatricula::STATUS_CONCLUIDA && empty($f['recusados']);
    }

    private function cobriuMapa(array $temas, array $itens): bool
    {
        foreach ($itens as $item) {
            if (! isset($temas[$item]) || ! empty($temas[$item]['faltantes']) || ! empty($temas[$item]['omitidas'])) {
                return false;
            }
        }

        return true;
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

    private function cedulas(array $onus, string $chave = 'garantias'): array
    {
        $riscos = [];
        foreach ($onus as $registro) {
            $tipo = $registro['tipo'] ?? '';
            if ($tipo === 'cedula' || ($tipo === 'outro' && preg_match('/c[eé]dula\s+(?:rural|de cr[eé]dito)/iu', ($registro['trecho'] ?? '').' '.($registro['observacao'] ?? '')))) {
                $riscos[] = $this->garantiaRegistrada('Cédula de crédito', $registro['trecho'] ?? $registro['ato'] ?? null, $chave);
            }
        }

        return $riscos;
    }

    private function garantiaRegistrada(string $nome, ?string $trecho, string $chave = 'garantias'): array
    {
        return $this->risco($chave, 'amarelo', $nome.' em vigor na matrícula.', 'A terra pode estar vinculada a um financiamento.', 'Peça ao credor o saldo e as condições de liberação da garantia.', 'Matrícula', $trecho);
    }

    private function riscosAmbientais(array $temas, bool $consultouAutorizacoes, string $chave = 'ambiental'): array
    {
        $riscos = [];
        if ((int) data_get($temas, 'embargos.total', 0) > 0) {
            $embargo = $temas['embargos']['feicoes'][0] ?? [];
            $riscos[] = $this->risco($chave, 'vermelho', 'Há embargo ambiental na área.', 'O uso da parte embargada pode estar restrito.', 'Confirme o embargo e as condições de liberação com o órgão ambiental.', $embargo['orgao'] ?? 'Ibama e ICMBio', $embargo['numero'] ?? null);
        }
        if ((int) data_get($temas, 'terras_indigenas.total', 0) > 0) {
            $riscos[] = $this->risco($chave, 'vermelho', 'O mapa indica sobreposição com terra indígena.', 'A situação da área precisa ser verificada na Funai.', 'Confira o limite oficial da terra indígena antes de negociar.', 'Funai', data_get($temas, 'terras_indigenas.feicoes.0.nome'));
        }
        foreach ($temas['ucs']['feicoes'] ?? [] as $uc) {
            $grupo = Str::slug((string) ($uc['grupo'] ?? ''));
            $categoria = Str::slug((string) ($uc['categoria'] ?? ''));
            if (in_array($grupo, ['pi', 'protecao-integral'], true)
                || preg_match('/^(estacao-ecologica|reserva-biologica|parque|monumento-natural|refugio-de-vida-silvestre)(-|$)/', $categoria) === 1) {
                $riscos[] = $this->risco($chave, 'vermelho', 'O mapa indica sobreposição com unidade de conservação de proteção integral.', 'A unidade tem regras próprias de uso.', 'Confirme o limite e as restrições com o gestor da unidade.', $uc['orgao'] ?? 'CNUC e ICMBio', $uc['nome'] ?? null);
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

    private function trabalhoEscravo(array $vendedores, string $chave = 'vendedor'): array
    {
        $riscos = [];
        foreach ($vendedores as $vendedor) {
            if (($vendedor['linhas']['sit_trabalho_escravo']['situacao'] ?? null) === LeitorResultados::POSITIVA) {
                $nome = ($vendedor['nome'] ?? '') ?: ($chave === 'vendedor' ? 'O vendedor informado' : 'O proprietário informado');
                $riscos[] = $this->risco($chave, 'vermelho', $nome.' consta na lista de trabalho escravo.', $chave === 'vendedor' ? 'A lista oficial aponta uma ocorrência para quem vende.' : 'A lista oficial aponta uma ocorrência para um proprietário.', 'Confirme a ocorrência no cadastro do Ministério do Trabalho antes de negociar.', 'Ministério do Trabalho e Emprego');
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
        $numero = fn ($valor) => ltrim(preg_replace('/\\D/', '', (string) $valor) ?? '', '0');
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

    /** Matrícula e cartório formam o identificador. O município e a UF, quando conhecidos, desambiguam a serventia. */
    private function mesmaMatricula(array $registro, array $imovel): ?bool
    {
        $numero = fn ($valor) => ltrim(preg_replace('/\\D/', '', (string) $valor) ?? '', '0');
        $matricula = $numero($registro['matricula'] ?? null);
        $cartorio = $registro['cartorio'] ?? null;
        $identificador = is_array($cartorio) ? ($cartorio['cartorio'] ?? null) : $cartorio;
        if ($matricula === '') {
            return null;
        }
        if ($matricula !== $numero($imovel['matricula'] ?? null)) {
            return false;
        }
        if ($numero($identificador) === '') {
            return null;
        }

        $uf = is_array($cartorio) ? ($cartorio['uf'] ?? null) : ($registro['uf'] ?? null);
        $cidade = is_array($cartorio) ? ($cartorio['cidade'] ?? null) : ($registro['municipio'] ?? null);

        return $numero($identificador) === $numero($imovel['cartorio'] ?? null)
            && ($uf === null || strtoupper((string) $uf) === ($imovel['uf'] ?? null))
            && ($cidade === null || Str::slug((string) $cidade) === Str::slug((string) ($imovel['municipio'] ?? '')));
    }

    private function risco(string $chave, string $cor, string $resposta, ?string $significa, ?string $fazer, string $fonte, mixed $trecho = null): array
    {
        return compact('chave', 'cor', 'resposta', 'significa', 'fazer', 'fonte') + ['trecho' => $trecho === null ? null : (string) $trecho];
    }
}
