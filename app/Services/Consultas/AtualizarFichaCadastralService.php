<?php

namespace App\Services\Consultas;

use App\Support\Crt;
use App\Support\DataBr;
use App\Support\TextoOficial;
use Illuminate\Database\Eloquent\Model;

/**
 * Atualiza a ficha cadastral (Participante ou Cliente) com os dados da consulta
 * (CadastroFonte / minhareceita), preenchendo o que está vazio e atualizando os
 * campos voláteis e autoritativos da RFB (situação cadastral, regime tributário). O NOME é
 * autoritativo desde 2026-09-24: sobrescreve sempre, pela regra de `NomeOficialNaFicha`.
 *
 * Pós-cutover (2026-06-07), a consulta de CNPJ roda no Laravel; antes era o n8n quem
 * preenchia a ficha. Sem isto, a ficha do participante/cliente fica vazia após consultar.
 */
class AtualizarFichaCadastralService
{
    public function __construct(private readonly NomeOficialNaFicha $nomeOficial) {}

    /** Campos da RFB que mudam no tempo → SEMPRE atualizam (sobrescrevem). */
    private const VOLATEIS = ['situacao_cadastral'];

    /**
     * @param  array<string,mixed>  $dados  resultado_dados (top-level mescla as fontes)
     */
    public function aplicar(Model $alvo, array $dados): bool
    {
        // Nome é identidade, e a Receita manda nele — inclusive no CPF, que não traz bloco
        // cadastral de topo. Regra e aviso de divergência vivem em NomeOficialNaFicha.
        $this->nomeOficial->aplicar($alvo, $dados);

        // Bloco cadastral (CadastroFonte) ausente não encerra mais o método: fontes PAGAS trazem
        // dados que a RFB não publica (IE do SINTEGRA/JUCESP), e um lote que marcou só SINTEGRA
        // não tem top-level cadastral. O early-return antigo jogava esse dado no lixo — o cliente
        // pagava e a ficha continuava vazia, pedindo a IE de novo na consulta seguinte.
        if (! isset($dados['razao_social']) && ! isset($dados['situacao_cadastral']) && ! isset($dados['cnaes'])) {
            return $this->aplicarSemCadastro($alvo, $dados);
        }

        $end = (array) ($dados['endereco'] ?? []);
        $cnaes = (array) ($dados['cnaes'] ?? []);
        $principal = collect($cnaes)->firstWhere('principal', true) ?? ($cnaes[0] ?? null);
        $secundarios = collect($cnaes)->where('principal', false)->values()->all();
        $logradouro = trim(implode(' ', array_filter([$end['tipo_logradouro'] ?? null, $end['logradouro'] ?? null])));

        $map = [
            'razao_social' => TextoOficial::semAspasDeBorda($dados['razao_social'] ?? null),
            'nome_fantasia' => $dados['nome_fantasia'] ?? null,
            'situacao_cadastral' => $dados['situacao_cadastral'] ?? null,
            'uf' => $end['uf'] ?? null,
            'cep' => $end['cep'] ?? null,
            'municipio' => $end['municipio'] ?? null,
            'codigo_municipal' => $end['codigo_municipio'] ?? null,
            'endereco' => $logradouro ?: null,
            'numero' => $end['numero'] ?? null,
            'complemento' => $end['complemento'] ?? null,
            'bairro' => $end['bairro'] ?? null,
            'telefone' => $dados['telefone_1'] ?? null,
            'email' => $dados['email'] ?? null,
            'capital_social' => $dados['capital_social'] ?? null,
            'natureza_juridica' => $dados['natureza_juridica'] ?? null,
            'porte' => $dados['porte'] ?? null,
            'data_inicio_atividade' => $dados['data_inicio_atividade'] ?? null,
            'cnae_principal' => $principal['codigo'] ?? null,
            'cnae_principal_descricao' => $principal['descricao'] ?? null,
            'cnaes_secundarios' => $secundarios ?: null,
            'qsa' => $dados['qsa'] ?? null,
        ];

        $fillable = $alvo->getFillable();
        $mudou = false;

        foreach ($map as $col => $valor) {
            if ($valor === null || $valor === '' || ! in_array($col, $fillable, true)) {
                continue;
            }

            $atual = $alvo->{$col};
            $vazio = $atual === null || $atual === '' || (is_array($atual) && count($atual) === 0);

            if (in_array($col, self::VOLATEIS, true) || $vazio) {
                $alvo->{$col} = $valor;
                $mudou = true;
            }
        }

        if ($this->aplicarRegime($alvo, $dados, $fillable)) {
            $mudou = true;
        }

        if ($this->aplicarCrt($alvo, $dados, $fillable)) {
            $mudou = true;
        }

        if ($this->aplicarInscricaoEstadual($alvo, $dados, $fillable)) {
            $mudou = true;
        }

        if ($this->aplicarJucesp($alvo, $dados, $fillable)) {
            $mudou = true;
        }

        if (in_array('ultima_consulta_em', $fillable, true)) {
            $alvo->ultima_consulta_em = now();
            $mudou = true;
        }

        if ($mudou) {
            $alvo->save();
        }

        return $mudou;
    }

    /**
     * Lote SEM bloco cadastral (ex.: usuário marcou só SINTEGRA). Enriquece o que fonte paga
     * entrega e a RFB não tem — hoje só a IE.
     *
     * **`ultima_consulta_em` NÃO é tocada aqui de propósito:** ela é o marcador de frescor do
     * cadastro (alimenta os alertas `consulta_vencida` e `nunca_consultado`). Estampá-la num lote
     * que não consultou o cadastro esconderia ficha velha atrás de uma consulta de outra natureza.
     */
    private function aplicarSemCadastro(Model $alvo, array $dados): bool
    {
        $fillable = $alvo->getFillable();

        $mudou = $this->aplicarInscricaoEstadual($alvo, $dados, $fillable);
        $mudou = $this->aplicarJucesp($alvo, $dados, $fillable) || $mudou;

        if (! $mudou) {
            return false;
        }

        $alvo->save();

        return true;
    }

    /**
     * Dados da JUCESP (ficha completa ou simples) que a RFB **não publicou**. Preenche-se-vazio,
     * sempre — a Junta é o registro do ATO societário, a RFB é o cadastro fiscal, e quando as duas
     * falam do mesmo campo a RFB manda (divergência vira alerta na F4 da spec, nunca escrita).
     *
     * Os três campos abaixo são os únicos que têm coluna e valem a persistência:
     * - `capital_social`: a RFB publica o capital declarado; a Junta, o REGISTRADO. Quando a RFB não
     *   trouxe (comum em empresa sem atualização recente), o da Junta é melhor que campo vazio.
     * - `data_inicio_atividade`: `inicio_atividades` da ficha, em `d/m/Y`.
     * - `razao_social`: o `nome` da Junta é a razão social registrada.
     *
     * NIRE, objeto social, tipo societário e o histórico de atos **não ganham coluna** (trava 3 da
     * spec): ficam no `resultado_dados` e são lidos read-only pela tela. Coluna só quando houver
     * filtro, gate ou JOIN pedindo o campo.
     */
    private function aplicarJucesp(Model $alvo, array $dados, array $fillable): bool
    {
        $bloco = [];
        foreach (['jucesp_completa', 'jucesp_ficha'] as $chave) {
            $bloco = (array) ($dados[$chave] ?? []);
            if ($bloco !== []) {
                break;
            }
        }

        if ($bloco === []) {
            return false;
        }

        $mudou = false;
        $novos = [
            'razao_social' => trim((string) data_get($bloco, 'identificadores.nome', '')),
            'capital_social' => data_get($bloco, 'dados.capital.valor'),
            'data_inicio_atividade' => DataBr::parse(data_get($bloco, 'dados.inicio_atividades')),
        ];

        foreach ($novos as $col => $valor) {
            if ($valor === null || $valor === '' || ! in_array($col, $fillable, true)) {
                continue;
            }

            $atual = $alvo->{$col};
            if ($atual !== null && $atual !== '') {
                continue;
            }

            $alvo->{$col} = $valor;
            $mudou = true;
        }

        return $mudou;
    }

    /**
     * IE de fonte paga. Preenche-se-vazio SEMPRE — nunca é volátil.
     *
     * A minhareceita não devolve IE: ela entra por EFD 0000/0150, XML, digitação na ficha do painel
     * ou, agora, pelo SINTEGRA/JUCESP já pagos no lote. Valor existente vence por regra: pode ter
     * vindo da mão do usuário (ver `docs/plataforma/camada-consultas/ficha-alvo-painel.md`) e sobrescrever seria
     * descartar o dado de quem conhece a empresa. Divergência entre o cadastro e o SINTEGRA é
     * assunto do alerta `ficha_divergente` (F4), não de escrita.
     */
    private function aplicarInscricaoEstadual(Model $alvo, array $dados, array $fillable): bool
    {
        if (! in_array('inscricao_estadual', $fillable, true)) {
            return false;
        }

        $atual = trim((string) $alvo->inscricao_estadual);
        if ($atual !== '') {
            return false;
        }

        $ie = $this->ieDeFontePaga($dados);
        if ($ie === null) {
            return false;
        }

        $alvo->inscricao_estadual = $ie;

        return true;
    }

    /**
     * SINTEGRA primeiro (é a fonte cujo produto É a inscrição estadual), JUCESP como fallback —
     * lá a IE é um campo lateral da ficha da Junta.
     *
     * Dois filtros que não são preciosismo:
     * - **"ISENTO"/"NÃO CONTRIBUINTE" não é número de inscrição.** Gravar o texto deixaria o campo
     *   não-vazio e blindaria a IE real para sempre, além de virar param inválido na CND Estadual.
     *   Exigimos ≥ 2 dígitos.
     * - **20 caracteres é o teto de `clientes.inscricao_estadual`** (`participantes` é 255). Valor
     *   mais longo é lixo da origem e estouraria a coluna no meio do fechamento do lote.
     */
    private function ieDeFontePaga(array $dados): ?string
    {
        $candidatos = [
            data_get($dados, 'ccc_ie.inscricao_estadual'),
            data_get($dados, 'sintegra.inscricao_estadual'),
            data_get($dados, 'jucesp_completa.identificadores.inscricao_estadual'),
            data_get($dados, 'jucesp_ficha.identificadores.inscricao_estadual'),
        ];

        foreach ($candidatos as $candidato) {
            $ie = trim((string) ($candidato ?? ''));

            if ($ie === '' || strlen($ie) > 20) {
                continue;
            }

            if (strlen(preg_replace('/\D/', '', $ie)) < 2) {
                continue;
            }

            return $ie;
        }

        return null;
    }

    /**
     * CRT (código de regime na NF-e) derivado do regime que a RFB publica.
     *
     * Não é volátil como o regime: o CRT é DECLARAÇÃO do emitente, e o cadastro é o
     * lado "esperado" da comparação `CRT_DIVERGENTE`. Preenche-se-vazio — valor posto
     * na mão (único que sabe de excesso de sublimite, CRT 2) nunca é sobrescrito.
     *
     * Regime estimado pelo sistema não deriva CRT: é heurística de CNAE/porte, e um
     * CRT chutado viraria alerta de divergência contra o XML real do contribuinte.
     */
    private function aplicarCrt(Model $alvo, array $dados, array $fillable): bool
    {
        if (! in_array('crt', $fillable, true) || Crt::valido($alvo->crt) !== null) {
            return false;
        }

        if (($dados['regime_tributario_origem'] ?? null) === RegimeEstimadoResolver::ORIGEM) {
            return false;
        }

        // Flags do cadastro vencem o texto: são o dado bruto da RFB, sem humanização.
        $crt = match (true) {
            $this->flagLigada($dados['mei'] ?? null) => Crt::MEI,
            $this->flagLigada($dados['simples_nacional'] ?? null) => Crt::SIMPLES,
            default => Crt::doRegime($dados['regime_tributario'] ?? $alvo->regime_tributario),
        };

        if ($crt === null) {
            return false;
        }

        $alvo->crt = $crt;

        return true;
    }

    private function flagLigada(mixed $valor): bool
    {
        return $valor === true || $valor === 1 || $valor === '1' || $valor === 'true';
    }

    /**
     * Regime tributário é volátil (sempre atualiza), MAS com hierarquia de origem:
     * RFB direta > RFB da matriz > estimado pelo sistema. Estimativa nunca sobrescreve
     * regime real já persistido; regime real sempre vence (e limpa origem/nota antigas).
     * A nota anda JUNTO com o regime — consulta nova com regime direto (sem nota) limpa
     * a nota antiga, senão a ficha exibiria "Lucro Real — foi optante do Simples..." velho.
     */
    private function aplicarRegime(Model $alvo, array $dados, array $fillable): bool
    {
        $regime = trim((string) ($dados['regime_tributario'] ?? ''));
        if ($regime === '' || ! in_array('regime_tributario', $fillable, true)) {
            return false;
        }

        $origem = $dados['regime_tributario_origem'] ?? null; // null (RFB) | 'matriz' | 'estimado'

        $atual = trim((string) $alvo->regime_tributario);
        $origemAtual = in_array('regime_tributario_origem', $fillable, true)
            ? $alvo->regime_tributario_origem
            : null;
        $atualEhReal = $atual !== ''
            && strcasecmp($atual, 'Não informado') !== 0
            && $origemAtual !== 'estimado';

        if ($origem === 'estimado' && $atualEhReal) {
            return false;
        }

        $mudou = false;
        $novos = [
            'regime_tributario' => $regime,
            'regime_tributario_origem' => $origem,
            'regime_tributario_nota' => $dados['regime_tributario_nota'] ?? null,
        ];
        foreach ($novos as $col => $valor) {
            if (! in_array($col, $fillable, true)) {
                continue;
            }
            if ($alvo->{$col} !== $valor) {
                $alvo->{$col} = $valor;
                $mudou = true;
            }
        }

        return $mudou;
    }
}
