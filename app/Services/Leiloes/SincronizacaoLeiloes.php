<?php

namespace App\Services\Leiloes;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SincronizacaoLeiloes
{
    public function __construct(
        private readonly PosicaoGeoSampa $geo,
        private readonly ReferenciaLeilao $referencia,
    ) {}

    public static function view(string $chave): string
    {
        if (! preg_match('/^[a-z]+$/D', $chave) || ! array_key_exists($chave, config('leiloes.fontes', []))) {
            throw new RuntimeException('Fonte de leilões desconhecida.');
        }

        return 'lista_leiloes_'.$chave;
    }

    /** @return array{linhas: int, erros: int, versao: string} */
    public function executar(FonteLeiloes $fonte, NavegadorLeiloes $nav): array
    {
        $chave = $fonte->chave();
        $view = self::view($chave);
        $db = DB::connection('rfb');
        $lista = 'leiloes_'.$chave;
        $ledger = fn () => $db->table('lista_publica_carga');
        $anterior = $ledger()->where('lista', $lista)->whereNotNull('terminada_em')->whereNull('erro')->orderByDesc('id')->first();
        $id = $ledger()->insertGetId(['lista' => $lista, 'tabela' => 'pendente', 'iniciada_em' => now()]);
        $tabela = $view.'_c'.$id;
        $erro = 'Falha ao listar os anúncios.';

        try {
            $ledger()->where('id', $id)->update(['tabela' => $tabela]);
            $urls = array_unique($fonte->listar($nav));
            $registros = [];
            $erros = 0;
            foreach ($urls as $url) {
                try {
                    $imovel = $fonte->ler($nav->pagina($url), $url);
                    if ($imovel === null) {
                        continue;
                    }
                    if (blank($imovel['codigo'] ?? null) || empty($imovel['datas'])) {
                        throw new RuntimeException('Anúncio sem identificação ou datas.');
                    }
                    $imovel['datas'] = array_map(fn ($data) => Arr::only($data, ['ordem', 'data', 'valor']), $imovel['datas']);
                    $imovel['ultima_data'] = max(array_map(function ($data) {
                        if (blank($data['data'] ?? null)) {
                            throw new RuntimeException('Praça sem data.');
                        }

                        return CarbonImmutable::parse($data['data'])->getTimestamp();
                    }, $imovel['datas']));
                    $registros[$imovel['codigo']] = $imovel;
                } catch (ColetaRecusada $e) {
                    throw $e;
                } catch (Throwable $e) {
                    $erros++;
                    // Só a mensagem escrita por nós. A de outras falhas pode trazer trechos da página.
                    Log::warning('Leilão não lido.', ['fonte' => $chave, 'url' => strtok($url, '?'),
                        'motivo' => $e::class === RuntimeException::class ? $e->getMessage() : $e::class]);
                }
            }

            $linhas = count($registros);
            $erro = "{$linhas} anúncios válidos e {$erros} erros em ".count($urls).' páginas.';
            $minimo = max(1, (int) config("leiloes.fontes.{$chave}.minimo"));
            $queda = (float) config('leiloes.queda_maxima', 0.5);
            if ($erros * 5 > count($urls) || $linhas < $minimo || $linhas < ($anterior->linhas ?? 0) * (1 - $queda)) {
                throw new RuntimeException('Carga abaixo dos limites de qualidade.');
            }

            $erro = 'Falha ao enriquecer ou publicar a carga.';
            $posicoes = $anterior && $db->selectOne('select to_regclass(?) as r', [$view])->r
                ? $db->table($view)->whereNotNull('posicao')->pluck('posicao', 'endereco')->all() : [];
            $lote = [];
            foreach ($registros as $imovel) {
                $lote[] = $this->linha($fonte, $imovel, $posicoes);
            }

            $versao = now()->utc()->format('Y-m-d\TH:i:s\Z');
            $this->publicar($db, $id, $tabela, $view, $anterior?->tabela, $lote, $versao);

            return compact('linhas', 'erros', 'versao');
        } catch (Throwable $e) {
            // A mensagem original pode conter trechos da página ou parâmetros da consulta.
            if ($e instanceof ColetaRecusada) {
                $erro = 'Coleta recusada pela fonte.';
            }
            $ledger()->where('id', $id)->update(['terminada_em' => now(), 'erro' => $erro]);

            throw new RuntimeException($erro);
        }
    }

    private function linha(FonteLeiloes $fonte, array $imovel, array &$posicoes): array
    {
        $endereco = [$imovel['logradouro'], $imovel['numero'], $imovel['complemento']];
        // O SQL municipal só entra na comparação. A tabela guarda a assinatura do endereço.
        $assinatura = hash('sha256', json_encode([...$endereco, $imovel['bairro'], $imovel['cep'], $imovel['contribuinte']], JSON_THROW_ON_ERROR));
        if (! array_key_exists($assinatura, $posicoes)) {
            $posicao = $this->geo->localizar($imovel);
            $posicoes[$assinatura] = $posicao ? json_encode($posicao, JSON_THROW_ON_ERROR) : null;
        }
        $area = $areaTipo = null;
        foreach (['privativa', 'total', 'terreno'] as $tipo) {
            if (($imovel['area_'.$tipo] ?? 0) > 0) {
                $area = (float) $imovel['area_'.$tipo];
                $areaTipo = $tipo;
                break;
            }
        }

        $dados = [
            'id' => $fonte->chave().'-'.$imovel['codigo'], 'fonte' => $fonte->chave(), 'leiloeiro' => $fonte->nome(),
            'url' => $imovel['url'], 'titulo' => $imovel['titulo'], 'tipo' => $imovel['tipo'], 'modalidade' => $imovel['modalidade'],
            'endereco' => implode(', ', array_filter($endereco, fn ($v) => filled($v))),
            'logradouro' => $endereco[0], 'numero' => $endereco[1], 'complemento' => $endereco[2],
            'bairro' => $imovel['bairro'], 'cep' => $imovel['cep'],
            'area' => $area, 'area_tipo' => $areaTipo, 'datas' => $imovel['datas'],
            'avaliacao' => $imovel['avaliacao'], 'ocupacao' => $imovel['ocupacao'], 'alertas' => $imovel['alertas'],
            'fotos' => $imovel['fotos'] ?? [],
            'referencia' => $this->referencia->calcular($imovel),
        ];

        return [
            'codigo' => $imovel['codigo'], 'endereco' => $assinatura, 'posicao' => $posicoes[$assinatura],
            'ultima_data' => CarbonImmutable::createFromTimestampUTC($imovel['ultima_data'])->toIso8601String(),
            'dados' => json_encode($dados, JSON_THROW_ON_ERROR),
        ];
    }

    private function publicar(Connection $db, int $id, string $tabela, string $view, ?string $anterior, array $lote, string $versao): void
    {
        // Só a publicação segura a transação. O PostgreSQL desfaz DDL, troca e ledger juntos.
        $db->transaction(function () use ($db, $id, $tabela, $view, $anterior, $lote, $versao) {
            $db->statement("create table {$tabela} (codigo text primary key, endereco char(64) not null,
                posicao jsonb, ultima_data timestamptz not null, dados jsonb not null)");
            foreach (array_chunk($lote, 500) as $parte) {
                $db->table($tabela)->insert($parte);
            }
            $db->statement("create or replace view {$view} as select *, '{$versao}'::text as atualizado_em from {$tabela}");
            if ($anterior && preg_match('/^'.$view.'_c\d+$/D', $anterior)) {
                $db->statement("drop table if exists {$anterior}");
            }
            $db->table('lista_publica_carga')->where('id', $id)->update([
                'terminada_em' => now(), 'linhas' => count($lote), 'versao' => $versao,
            ]);
        });
    }
}
