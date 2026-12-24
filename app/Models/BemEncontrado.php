<?php

namespace App\Models;

use App\Support\Bem;
use App\Support\Documento;
use App\Support\NomeFonte;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um bem rastreado em base oficial no nome de um CPF/CNPJ (produto "Busca de Bens").
 *
 * Projeção POR BEM do que `consulta_resultados` guarda POR FONTE. A tabela é derivada: o payload
 * cru continua sendo a verdade, e reprocessar um lote reconstrói estas linhas.
 *
 * 🔴 A existência da linha NÃO afirma propriedade — ler `vinculo`/`confianca` antes de escrever
 * qualquer frase na tela. Spec: docs/produtos/busca-de-bens/README.md §1.
 */
class BemEncontrado extends Model
{
    protected $table = 'bens_encontrados';

    public const ALVO_PARTICIPANTE = 'participante';

    public const ALVO_CLIENTE = 'cliente';

    /**
     * Fonte das linhas que o USUÁRIO criou à mão.
     *
     * Não é chave de catálogo: nada cobra por ela, e nenhum executor a produz. O rótulo humano
     * mora em `config/consultas.php` (`fonte_nome.associacao_usuario`) — sem ele, `NomeFonte::de()`
     * humanizaria para "Associacao Usuario" e a tela mostraria a chave crua com outra roupa.
     */
    public const FONTE_ASSOCIACAO_USUARIO = 'associacao_usuario';

    /**
     * Chave do jsonb onde mora a associação DECLARADA pelo usuário.
     *
     * 🔴 Aninhada, pelo mesmo motivo de {@see self::CLASSIFICACAO_USUARIO}: `persistir()` funde os
     * detalhes que a origem devolve por cima dos que já existem, e um provedor que um dia
     * devolvesse um campo chamado `nota` apagaria em silêncio o motivo que o advogado escreveu.
     */
    public const ASSOCIACAO_USUARIO = 'associacao_usuario';

    protected $fillable = [
        'user_id',
        'cliente_id',
        'participante_id',
        'alvo_tipo',
        'alvo_documento',
        'tipo',
        'identificador',
        'vinculo',
        'confianca',
        'descricao',
        'uf',
        'municipio',
        'medida_tipo',
        'medida_valor',
        'fonte',
        'consulta_lote_id',
        'consultado_em',
        'detalhes',
    ];

    protected function casts(): array
    {
        return [
            'detalhes' => 'array',
            'consultado_em' => 'datetime',
            'medida_valor' => 'decimal:4',
        ];
    }

    public function pessoa(): BelongsTo
    {
        return $this->belongsTo(Pessoa::class);
    }

    public function participante(): BelongsTo
    {
        return $this->belongsTo(Participante::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(ConsultaLote::class, 'consulta_lote_id');
    }

    public function scopeDoUsuario($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeDoAlvo($query, string $alvoTipo, string $documento)
    {
        return $query->where('alvo_tipo', $alvoTipo)
            ->where('alvo_documento', Documento::normalizar($documento) ?? '');
    }

    /**
     * A declaração do usuário sobre este bem — quem associou, quando e por quê.
     *
     * 🔴 **Sobrevive à PROMOÇÃO.** Quando uma consulta paga chega depois e promove a linha para
     * `REGISTRO_OFICIAL`, o vínculo passa a ser o da origem — mas a nota continua aqui, e é ela
     * que explica por que aquela placa entrou no dossiê antes de qualquer consulta. Apagá-la na
     * promoção deixaria o dossiê sem resposta para "de onde veio isto?".
     *
     * @return array{nota: ?string, por_nome: ?string, em: ?string}|null
     */
    public function associacaoUsuario(): ?array
    {
        $d = (array) ($this->detalhes ?? []);
        $a = is_array($d[self::ASSOCIACAO_USUARIO] ?? null) ? $d[self::ASSOCIACAO_USUARIO] : null;

        if ($a === null) {
            return null;
        }

        return [
            'nota' => $this->textoDetalhe($a, 'nota'),
            'por_nome' => $this->textoDetalhe($a, 'por_nome'),
            'em' => $this->textoDetalhe($a, 'em'),
        ];
    }

    /** Linha que só existe porque alguém a digitou — nenhuma origem a devolveu ainda. */
    public function ehAssociacaoManual(): bool
    {
        return $this->fonte === self::FONTE_ASSOCIACAO_USUARIO;
    }

    public function rotuloTipo(): string
    {
        return Bem::rotuloTipo($this->tipo);
    }

    public function rotuloVinculo(): string
    {
        return Bem::rotuloVinculo($this->vinculo);
    }

    public function rotuloConfianca(): string
    {
        return Bem::rotuloConfianca($this->confianca);
    }

    public function medidaFormatada(): ?string
    {
        return Bem::medidaFormatada($this->medida_tipo, $this->medida_valor);
    }

    /**
     * Título CURTO da linha.
     *
     * ⚠️ Sem identificador (o crédito do BCB não tem), o título é o rótulo do tipo — nunca a
     * descrição. A descrição é um parágrafo em algumas fontes, e usá-la como título fez o card do
     * BCB virar um bloco de texto em negrito que empurrou os badges para fora do lugar. A
     * descrição continua sendo exibida, no corpo, onde cabe.
     */
    public function titulo(): string
    {
        $id = trim((string) $this->identificador);

        return $id === '' ? $this->rotuloTipo() : $this->rotuloTipo().' · '.$id;
    }

    /**
     * O bloco registral do bem: onde está registrado e se o registro está CONFIRMADO.
     *
     * 🔴 Existe porque `detalhes` (jsonb) não era renderizado em lugar nenhum. Depois de pagar o
     * `sigef_detalhes_parcela`, o usuário via a linha exatamente igual — cartório, matrícula e,
     * pior, o `registro_situacao` ficavam no banco sem chegar à tela. O smoke de 2026-08-15 mostrou
     * `"Não confirmado"` na PRIMEIRA parcela real, ou seja: o dado que a chamada compra é
     * justamente o que estava invisível.
     *
     * `confirmado` tem três estados. `null` é "a origem não disse" — e não pode virar ✔ nem ✖.
     *
     * @return array{cartorio: ?string, matricula: ?string, cns: ?string, situacao: ?string, confirmado: ?bool}|null
     */
    public function registro(): ?array
    {
        $d = (array) ($this->detalhes ?? []);

        $cartorio = $this->textoDetalhe($d, 'cartorio');

        $bloco = [
            'cartorio' => $cartorio,
            // Ordinal que o `registradores/matric/pedido` exige (1 = 1º RI). Mesmo regex que
            // `CotacaoRiDigital::opcaoCartorio()` usa no dropdown do ONR.
            //
            // 🔴 Devolve null quando o nome não traz ordinal ("Serviço de Registro de Imóveis de
            // Caeté-MG"). Chutar 1 num município com vários RIs protocola no cartório errado e
            // queima emolumento que não estorna — o campo fica em branco e quem escolhe é o usuário.
            'cartorio_numero' => $cartorio !== null && preg_match('/^\s*0*(\d+)\s*º/u', $cartorio, $m) === 1
                ? (int) $m[1]
                : null,
            'matricula' => $this->textoDetalhe($d, 'matricula'),
            'cns' => $this->textoDetalhe($d, 'cns'),
            'situacao' => $this->textoDetalhe($d, 'registro_situacao'),
            'confirmado' => array_key_exists('registro_confirmado', $d) && $d['registro_confirmado'] !== null
                ? (bool) $d['registro_confirmado']
                : null,
        ];

        return array_filter($bloco, fn ($v) => $v !== null) === [] ? null : $bloco;
    }

    /**
     * Chave do jsonb onde mora a classificação DECLARADA pelo usuário.
     *
     * 🔴 Aninhada, e não solta em `detalhes.zona`, porque `PatrimonioService::persistir()` funde os
     * detalhes que a origem devolve por cima dos que já existem: uma fonte futura que devolvesse um
     * campo chamado `zona` apagaria em silêncio a declaração de quem leu a matrícula. Chave própria
     * não colide com campo de provedor, hoje nem depois.
     */
    public const CLASSIFICACAO_USUARIO = 'classificacao_usuario';

    /**
     * O que se sabe sobre ZONA e DOMÍNIO deste imóvel, e quem disse.
     *
     * Duas origens possíveis, e a precedência é deliberada:
     *
     * 1. **Declaração do usuário** — ele leu a matrícula (emitida aqui ou fora) e gravou. É o
     *    documento falando, ainda que pela mão dele. Vence.
     * 2. **Inferência de outra base** — hoje só o INCRA, casando a matrícula da parcela certificada
     *    com a que a Pesquisa Prévia trouxe (`PatrimonioService::marcarZonaRural()`).
     *
     * 🔴 Ausência é ausência: o registro de imóveis NÃO publica zona, então imóvel do ONR sem
     * declaração e sem cruzamento fica com `zona = null` e a tela diz "não informada". Chutar
     * "urbana" pelo tipo foi exatamente o defeito corrigido em 2026-08-29.
     *
     * @return array{zona: ?string, zona_rotulo: ?string, dominio: ?string, dominio_rotulo: ?string, origem: ?string, origem_rotulo: ?string, declarada_por: ?string, declarada_em: ?string}
     */
    public function classificacao(): array
    {
        $d = (array) ($this->detalhes ?? []);
        $usuario = is_array($d[self::CLASSIFICACAO_USUARIO] ?? null) ? $d[self::CLASSIFICACAO_USUARIO] : [];

        $zonaUsuario = $this->valorDe($usuario['zona'] ?? null, array_keys(Bem::ZONAS));
        $dominioUsuario = $this->valorDe($usuario['dominio'] ?? null, array_keys(Bem::DOMINIOS));
        $zonaOrigem = $this->valorDe($d['zona'] ?? null, array_keys(Bem::ZONAS));

        // Terreno da União tem tipo próprio (SPU/RIP, sem matrícula): quando o bem JÁ é desse tipo,
        // o domínio não é palpite de ninguém — é o que a fonte devolveu.
        $dominio = $dominioUsuario
            ?? ($this->tipo === Bem::TIPO_IMOVEL_UNIAO ? Bem::DOMINIO_UNIAO : null);

        $zona = $zonaUsuario ?? $zonaOrigem;
        $origem = match (true) {
            $zonaUsuario !== null || $dominioUsuario !== null => Bem::CLASSIFICACAO_ORIGEM_USUARIO,
            $zonaOrigem !== null => $this->textoDetalhe($d, 'zona_origem'),
            default => null,
        };

        return [
            'zona' => $zona,
            'zona_rotulo' => Bem::rotuloZona($zona),
            'dominio' => $dominio,
            'dominio_rotulo' => Bem::rotuloDominio($dominio),
            'origem' => $origem,
            'origem_rotulo' => $origem === Bem::CLASSIFICACAO_ORIGEM_USUARIO
                ? 'Informado por você'
                : ($origem !== null ? NomeFonte::de($origem) : null),
            'declarada_por' => $this->textoDetalhe($usuario, 'por_nome'),
            'declarada_em' => $this->textoDetalhe($usuario, 'em'),
        ];
    }

    /** O bem aceita classificação manual de zona/domínio? Só imóvel — carro não tem zona. */
    public function aceitaClassificacao(): bool
    {
        return Bem::ehImovel($this->tipo);
    }

    /** Valor do vocabulário fechado, ou `null` — string livre vinda do jsonb nunca vira rótulo. */
    private function valorDe(mixed $valor, array $permitidos): ?string
    {
        $texto = is_string($valor) ? trim($valor) : '';

        return in_array($texto, $permitidos, true) ? $texto : null;
    }

    private function textoDetalhe(array $detalhes, string $chave): ?string
    {
        $valor = trim((string) ($detalhes[$chave] ?? ''));

        return $valor === '' ? null : $valor;
    }

    /** O bem é do tipo que só a confirmação registral resolve? Governa a oferta de aprofundamento. */
    public function aceitaAprofundamento(): bool
    {
        return in_array($this->tipo, [
            ...Bem::TIPOS_IMOVEL,
            // Veículo entrou em 2026-08-27, e é o tipo que mais precisa: a descoberta por CPF lê
            // uma base ANUAL sem data de aquisição, então todo carro que ela devolve nasce indício
            // e pode já ter sido vendido. Quem fecha é a consulta por placa.
            Bem::TIPO_VEICULO,
        ], true) && $this->confianca !== Bem::CONFIANCA_CONFIRMADO;
    }
}
