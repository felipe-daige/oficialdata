<?php

namespace App\Services\Consultas;

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Services\Consultas\Aplicabilidade\Matriz;
use App\Support\Consultas\FontesRetiradas;
use App\Support\DataInformada;
use App\Support\Documento;
use App\Support\EscopoConsulta;
use App\Support\MunicipiosIbge;
use App\Support\NomeFonte;
use App\Support\Uf;
use Illuminate\Support\Facades\DB;

/**
 * "Consultar novamente" do lote À LA CARTE: a TELA de consulta, já preenchida.
 *
 * Até 2026-10-14 era um modal que refazia TODAS as fontes, em todos os alvos, a preço cheio e com
 * os parâmetros congelados. No lote 930 isso era pagar R$ 4,90 para repetir a consulta em MS — a UF
 * errada — sem poder corrigir o lugar nem desmarcar o que já tinha dado certo. E o uso real pede
 * outra coisa: de 68 voltas ao mesmo alvo em 45 dias, 34 foram para fontes DIFERENTES.
 *
 * Agora o botão é um link para `/app/consultas` com os alvos, as fontes e `reconsulta={lote}`. A
 * tela lê {@see self::contexto()} e devolve os dados com que o lote saiu como SUGESTÃO editável.
 * Preço, aplicabilidade, fonte pausada e lugar são decididos lá, pelo mesmo caminho de toda
 * consulta — não existe mais uma segunda regra de oferta montada no render da página do lote.
 *
 * O lote de PLANO (legado) continua com o modal da escada (`ConsultaController::reconsultaTudoPorPlano`).
 */
class ReconsultaPelaTela
{
    /** `alvo=` com mais que isto estoura o buffer de cabeçalho do nginx (8k) e a página volta 400. */
    public const MAX_ALVOS_NO_LINK = 50;

    /**
     * Campos do `_alvo_contexto` que voltam à tela. Lista FECHADA: o contexto nunca guardou
     * credencial (`PersistenciaCnpj::gravarContextoAlvo`), mas é aqui que um campo novo de lá
     * deixaria de virar campo do formulário sem ninguém decidir. Nomes idênticos aos do POST do
     * `executarFontes` — chave que não bate com a validação vira campo mudo.
     *
     * `uf`, `municipio` e `comarca` ficam de fora: são escopo, e voltam só quando foram ESCOLHIDOS
     * (ver {@see self::escopo()}). `nome` só volta para PF — no PJ é a razão social, e viraria campo.
     */
    private const CAMPOS = [
        'birthdate', 'nome_mae', 'nome_pai', 'uf_nascimento', 'titulo_eleitoral',
        'genero', 'rg', 'rg_digito', 'rg_expedicao', 'cin_expedicao', 'ano',
        'nacionalidade', 'estado_civil',
        'sql', 'cib', 'nirf', 'car', 'codigo_imovel', 'uf_sede', 'municipio_sede',
        'imovel_matricula', 'imovel_cartorio', 'imovel_municipio', 'imovel_uf',
        'parcela_codigo', 'cno', 'afericao', 'nire', 'registro', 'placa',
        'nome_busca', 'telefone', 'email',
        'imovel_logradouro', 'imovel_numero', 'imovel_cidade',
        'imovel_prefeitura', 'inscricao_imobiliaria',
    ];

    /**
     * Datas de lote ANTIGO foram gravadas quando a validação só olhava a forma; um `0002-04-08`
     * voltaria ao formulário e tomaria 422 no executar. Descartada, a fonte pede o dado de novo.
     */
    private const DATAS = ['birthdate', 'rg_expedicao', 'cin_expedicao'];

    /**
     * O botão da página do lote: o link para a tela, ou `null` quando o lote não tem fonte nem
     * alvo que ainda exista na carteira.
     *
     * @return array{modo:string, url:string, total_alvos:int, participante_ids:list<int>, cliente_ids:list<int>, fontes:list<string>, fontes_nomes:list<string>}|null
     */
    public function oferta(ConsultaLote $lote, int $userId): ?array
    {
        // O KYC se repete pela tela dele: a de Consultas cobraria fonte a fonte.
        if (isset($lote->resultado_resumo['kyc'])) {
            return null;
        }

        $fontes = FontesRetiradas::filtrar(array_unique(array_merge(
            array_filter((array) $lote->fontes_selecionadas, 'is_string'),
            $this->fontesDescartadasQueVoltam($lote->id),
        )));
        if ($fontes === []) {
            return null;
        }

        $resultados = ConsultaResultado::where('consulta_lote_id', $lote->id)->get(['participante_id', 'cliente_id']);
        $documentoValido = Documento::sqlEhDocumento('documento');

        $participanteIds = Participante::where('user_id', $userId)
            ->whereIn('id', $resultados->pluck('participante_id')->filter()->unique()->values())
            ->whereRaw($documentoValido)
            ->orderBy('id')
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        $clienteIds = Cliente::where('user_id', $userId)
            ->whereIn('id', $resultados->pluck('cliente_id')->filter()->unique()->values())
            ->whereRaw($documentoValido)
            ->orderBy('id')
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        $refs = array_merge(
            array_map(fn (int $id) => "participante:{$id}", $participanteIds),
            array_map(fn (int $id) => "cliente:{$id}", $clienteIds),
        );
        if ($refs === []) {
            return null;
        }

        $query = ['fonte' => implode(',', $fontes)]
            + (count($refs) <= self::MAX_ALVOS_NO_LINK ? ['alvo' => implode(',', $refs)] : [])
            + ['reconsulta' => $lote->id];

        return [
            'modo' => 'tela',
            'url' => route('app.consulta.nova').'?'.http_build_query($query),
            'total_alvos' => count($refs),
            'participante_ids' => $participanteIds,
            'cliente_ids' => $clienteIds,
            'fontes' => $fontes,
            'fontes_nomes' => array_map(fn (string $chave) => NomeFonte::de($chave), $fontes),
        ];
    }

    /**
     * Fontes que o usuário marcou e a matriz descartou em algum alvo por motivo que a reconsulta
     * pode mudar: lugar fora da cobertura, dado faltando, fonte parada. Elas não ficam em
     * `fontes_selecionadas` — só em `_fontes_excluidas` do resultado.
     *
     * 🔴 Lote 930→947: em Dourados/MS a CND Municipal saiu por cobertura; a reconsulta voltou para
     * a sede (Itajaí/SC, coberta) e rodou sem ela. `incompativel_tipo` fica de fora: fonte de CPF
     * num CNPJ não vira aplicável em lugar nenhum. Se ainda não couber, a tela descarta de novo,
     * sem cobrar.
     *
     * @return list<string>
     */
    private function fontesDescartadasQueVoltam(int $loteId): array
    {
        return ConsultaResultado::query()
            ->fromRaw("consulta_resultados, jsonb_each(consulta_resultados.resultado_dados->'_fontes_excluidas') AS excluida")
            ->where('consulta_resultados.consulta_lote_id', $loteId)
            ->whereRaw("jsonb_typeof(consulta_resultados.resultado_dados->'_fontes_excluidas') = 'object'")
            ->whereIn(DB::raw("excluida.value->>'motivo'"), [
                Matriz::FORA_DE_COBERTURA,
                Matriz::FALTA_DADO,
                Matriz::INDISPONIVEL,
            ])
            ->orderBy('excluida.key')
            ->distinct()
            ->pluck('excluida.key')
            ->all();
    }

    /**
     * Os dados com que o lote saiu, por alvo (`tipo:id`), para a tela pré-preencher. `null` para id
     * inválido ou lote de outra conta — o `where user_id` é o gate.
     *
     * @return array{lote_id:int, criado_em:?string, por_alvo:array<string, array<string, string>>}|null
     */
    public function contexto(mixed $loteId, int $userId): ?array
    {
        if (! is_scalar($loteId) || ! ctype_digit((string) $loteId)) {
            return null;
        }

        $lote = ConsultaLote::where('id', (int) $loteId)->where('user_id', $userId)->first(['id', 'created_at', 'fontes_selecionadas']);
        if (! $lote) {
            return null;
        }

        // O lugar escolhido só volta se alguma fonte do lote usava lugar POR ESCOLHA (tribunal,
        // junta, prévia de imóveis). Só com fontes do domicílio fiscal, lugar fora da sede foi erro.
        $lugarDeliberado = collect((array) $lote->fontes_selecionadas)->contains(
            fn ($chave) => is_string($chave)
                && EscopoConsulta::campos($chave) !== []
                && ! in_array($chave, EscopoConsulta::DOMICILIO_FISCAL, true),
        );

        $porAlvo = [];
        foreach (ConsultaResultado::where('consulta_lote_id', $lote->id)->get(['participante_id', 'cliente_id', 'resultado_dados']) as $resultado) {
            $ref = $resultado->cliente_id
                ? 'cliente:'.$resultado->cliente_id
                : 'participante:'.$resultado->participante_id;
            $porAlvo[$ref] = $this->dadosParaRefazer((array) ($resultado->resultado_dados ?? []), $lugarDeliberado);
        }

        return [
            'lote_id' => (int) $lote->id,
            'criado_em' => $lote->created_at?->copy()->timezone('America/Sao_Paulo')->format('d/m/Y'),
            'por_alvo' => $porAlvo,
        ];
    }

    /**
     * @param  array<string, mixed>  $dados  `resultado_dados` do alvo no lote
     * @return array<string, string>
     */
    private function dadosParaRefazer(array $dados, bool $lugarDeliberado): array
    {
        $contexto = (array) ($dados['_alvo_contexto'] ?? []);
        $campos = strtoupper((string) ($contexto['tipo_pessoa'] ?? '')) === 'PF'
            ? array_merge(['nome'], self::CAMPOS)
            : self::CAMPOS;

        $saida = [];
        foreach ($campos as $campo) {
            $valor = $contexto[$campo] ?? null;
            if (is_scalar($valor) && trim((string) $valor) !== '') {
                $saida[$campo] = trim((string) $valor);
            }
        }

        foreach (self::DATAS as $campo) {
            if (isset($saida[$campo])) {
                $data = DataInformada::normalizar($saida[$campo]);
                if ($data === null || $data === '') {
                    unset($saida[$campo]);
                } else {
                    $saida[$campo] = $data;
                }
            }
        }

        return $saida + $this->escopo($contexto, (array) ($dados['endereco'] ?? []), $lugarDeliberado);
    }

    /**
     * ONDE consultar volta só quando foi escolhido: o contexto diverge da sede que a Receita
     * devolveu neste resultado. Igual à sede, quem sugere é a tela (cadastro + sede da Receita),
     * e devolver o valor aqui o transformaria em escolha.
     *
     * 🔴 E só quando o lote tinha fonte de lugar DELIBERADO (`$lugarDeliberado`). Com a sede
     * conhecida e só fontes do domicílio fiscal ({@see EscopoConsulta::DOMICILIO_FISCAL}), o lugar
     * diferente foi erro, e repeti-lo prenderia o cliente num laço: o 930 voltaria em MS para
     * sempre. Sem sede conhecida (PF, cadastro que não rodou), o contexto é a única referência.
     *
     * UF e município viajam JUNTOS. O modal anterior mandava a UF sem o município, e a reconsulta
     * saía em "MS + ITAJAI", lugar nenhum. Sem endereço da Receita (PF, ou cadastro que não rodou),
     * o que estava no contexto volta como estava.
     *
     * @param  array<string, mixed>  $contexto
     * @param  array<string, mixed>  $endereco
     * @return array<string, string>
     */
    private function escopo(array $contexto, array $endereco, bool $lugarDeliberado): array
    {
        $uf = Uf::normalizar(is_string($contexto['uf'] ?? null) ? $contexto['uf'] : null);
        $ufSede = Uf::normalizar(is_string($endereco['uf'] ?? null) ? $endereco['uf'] : null);
        if ($ufSede !== '' && ! $lugarDeliberado) {
            return [];
        }
        $municipio = trim((string) ($contexto['municipio'] ?? ''));
        $municipioSede = trim((string) ($endereco['municipio'] ?? ''));
        $saida = [];

        if ($uf !== '' && $uf !== $ufSede) {
            $saida['uf'] = $uf;
            if ($municipio !== '') {
                $saida['municipio'] = $municipio;
            }
        } elseif ($municipio !== '' && ($municipioSede === '' || ! MunicipiosIbge::mesmoNome($municipio, $municipioSede))) {
            $saida['municipio'] = $municipio;
        }

        // A comarca não tem contrapartida no cadastro: só existe no contexto quando foi escolhida.
        $comarca = trim((string) ($contexto['comarca'] ?? ''));
        if ($comarca !== '') {
            $saida['comarca'] = $comarca;
        }

        return $saida;
    }
}
