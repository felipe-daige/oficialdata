<?php

namespace App\Services\Investigacao;

use App\Support\Documento;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class SincronizarAcervo
{
    private const LOTE = 100;

    public function __construct(private AcervoInvestigativo $acervo, private DonosDosAlvos $donos) {}

    /** Pula blocos já gravados sem transferir nem descompactar o JSONB de cada resultado. */
    public function executar(int $conta, int $apos): array
    {
        $base = DB::table('consulta_resultados as r')
            ->join('consulta_lotes as l', 'l.id', '=', 'r.consulta_lote_id')
            ->leftJoin('participantes as p', 'r.participante_id', '=', 'p.id')
            ->leftJoin('clientes as c', 'r.cliente_id', '=', 'c.id')
            ->where('l.user_id', $conta)->where('r.status', 'sucesso')
            ->where(fn ($q) => $q->whereNull('r.participante_id')->orWhere('p.user_id', $conta))
            ->where(fn ($q) => $q->whereNull('r.cliente_id')->orWhere('c.user_id', $conta))
            ->orderBy('r.id');

        // Liberar o primeiro lote cedo para um acervo vazio. Depois, amortizar as
        // requisições sem carregar mais de 100 resultados de uma vez na memória.
        $limite = $apos === 0 ? 1 : 5;
        $processados = 0;
        $alterado = false;

        // ID sozinho perderia resultados antigos que foram concluídos ou retificados.
        // xmin e ctid identificam a versão da linha no Postgres. Uma reescrita física
        // apenas invalida o atalho. O cache guarda só a marca do bloco, sem dados pessoais.
        $janela = self::LOTE * 10;
        do {
            $versoes = (clone $base)->where('r.id', '>', $apos)->limit($janela + 1)
                ->selectRaw('r.id, (r.id, r.xmin, r.ctid, p.xmin, p.ctid, c.xmin, c.ctid)::text versao')->get();
            if ($versoes->isEmpty()) {
                break;
            }
            $blocos = $versoes->take($janela)->chunk(self::LOTE);
            $chaves = $blocos->map(fn ($bloco) => "estudio:origens:v1:$conta:".$bloco->first()->id);
            $gravados = Cache::many($chaves->all());
            foreach ($blocos as $indice => $bloco) {
                $chave = $chaves[$indice];
                $versao = hash('sha256', $bloco->implode('versao', '|'));
                if (($gravados[$chave] ?? null) !== $versao) {
                    if ($processados >= $limite) {
                        return ['apos' => $apos, 'mais' => true, 'alterado' => $alterado];
                    }
                    $registros = $this->registros((clone $base)->whereIn('r.id', $bloco->pluck('id')));
                    $alterado = $this->acervo->registrarResultados($conta, $registros) || $alterado;
                    $alterado = $this->donos->aoSincronizar($conta, $registros) || $alterado;
                    Cache::put($chave, $versao, now()->addDay());
                    $processados++;
                }
                $apos = $bloco->last()->id;
            }
        } while ($versoes->count() > $janela);

        return ['apos' => $apos, 'mais' => false, 'alterado' => $alterado];
    }

    private function registros(Builder $base): array
    {
        $lotes = $base
            ->selectRaw("r.id, r.consulta_lote_id, coalesce(nullif(r.alvo_documento,''),p.documento,c.documento) documento,
             p.documento participante_doc,c.documento cliente_doc,p.razao_social participante_nome,coalesce(nullif(c.razao_social,''),c.nome) cliente_nome,
             r.resultado_dados #>> '{_alvo_contexto,documento}' contexto_doc, r.resultado_dados #>> '{_alvo_contexto,nome}' contexto_nome,
             r.resultado_dados->>'razao_social' razao_social,
             r.resultado_dados #>> '{cadastro_pf,cpf}' cadastro_doc,
             coalesce(nullif(r.resultado_dados #>> '{cadastro_pf,nome_civil}',''),r.resultado_dados #>> '{cadastro_pf,nome}') cadastro_nome,
             r.resultado_dados #>> '{investigativa_cpf,nome}' investigativa_nome,
             coalesce(nullif(r.resultado_dados #>> '{titular_telefone,telefone}', ''), r.resultado_dados #>> '{_alvo_contexto,telefone}') telefone,
             coalesce(nullif(r.resultado_dados #>> '{confirmacao_veicular,placa}', ''), r.resultado_dados #>> '{_alvo_contexto,placa}') placa,
             r.resultado_dados #>> '{titular_telefone,titular_nome}' titular_nome,
             r.resultado_dados #>> '{confirmacao_veicular,proprietario_documento}' proprietario,
             r.resultado_dados #>> '{confirmacao_veicular,proprietario_nome}' proprietario_nome,
             r.resultado_dados #>> '{confirmacao_veicular,possuidor_documento}' possuidor,
             r.resultado_dados #>> '{confirmacao_veicular,possuidor_nome}' possuidor_nome,
             r.resultado_dados->'investigativa_cpf'->'parentes' parentes, r.resultado_dados->'titular_telefone'->>'titular_documento' titular")->get();
        $registros = [];
        foreach ($lotes as $r) {
            $doc = Documento::normalizar($r->documento ?: $r->contexto_doc);
            $partida = null;
            if (Documento::valido($doc)) {
                $nomes = [
                    Documento::normalizar($r->participante_doc) === $doc ? $r->participante_nome : null,
                    Documento::normalizar($r->cliente_doc) === $doc ? $r->cliente_nome : null,
                    Documento::normalizar($r->cadastro_doc) === $doc ? $r->cadastro_nome : null,
                    Documento::ehCpf($doc) ? $r->investigativa_nome : $r->razao_social,
                    Documento::normalizar($r->contexto_doc) === $doc ? $r->contexto_nome : null,
                ];
                $nome = collect($nomes)->first(fn ($n) => trim((string) $n) !== '' && Documento::normalizar($n) !== $doc);
                $partida = $doc;
                $registros[] = ['documento' => $doc, 'nome' => $nome, 'tipo' => 'resultado', 'ref' => (string) $r->id,
                    'fonte' => 'Consulta '.$r->consulta_lote_id, 'papel' => 'Consultado', 'partida' => null];
            }
            foreach ([
                [$r->titular, $r->titular_nome, 'titular_telefone', 'Titular indicado', $r->telefone],
                [$r->proprietario, $r->proprietario_nome, 'confirmacao_veicular', 'Proprietário', $r->placa],
                [$r->possuidor, $r->possuidor_nome, 'confirmacao_veicular', 'Possuidor', null],
            ] as [$documento, $nome, $fonte, $papel, $alvo]) {
                if (Documento::valido($documento)) {
                    $registros[] = ['documento' => Documento::normalizar($documento), 'nome' => $nome, 'tipo' => 'vinculo',
                        'ref' => (string) $r->id, 'fonte' => $fonte, 'papel' => $papel, 'partida' => $partida, 'alvo' => $alvo];
                }
            }
            if (! $partida) {
                continue;
            }
            foreach ((array) json_decode($r->parentes ?? '[]', true) as $item) {
                $cpf = $item['cpf'] ?? null;
                if (is_string($cpf) && Documento::ehCpf($cpf) && Documento::valido($cpf)) {
                    $registros[] = ['documento' => Documento::normalizar($cpf), 'nome' => is_string($item['nome'] ?? null) ? $item['nome'] : null,
                        'tipo' => 'vinculo', 'ref' => (string) $r->id, 'fonte' => 'investigativa_cpf', 'papel' => 'Possível parente', 'partida' => $partida];
                }
            }
        }

        return $registros;
    }
}
