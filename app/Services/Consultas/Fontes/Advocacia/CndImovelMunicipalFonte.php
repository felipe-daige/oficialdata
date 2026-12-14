<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteCoberturaAlvo;
use App\Services\Consultas\Contracts\FonteDocumentoOficialDaOrigem;
use App\Support\Consultas\InscricaoImobiliaria;

/**
 * Certidão de débitos do IMÓVEL (IPTU e taxas do imóvel), emitida no sistema da prefeitura pela
 * inscrição imobiliária.
 *
 * Existe para a compra de imóvel: a escritura cobra a quitação do IPTU (o débito acompanha o
 * imóvel, CTN art. 130). Começou fora de SP capital, onde o R2 não tinha dado municipal do imóvel,
 * e desde 27/11/2026 cobre também SP capital (certidão anônima do DUC) e Belo Horizonte.
 * Não há API nacional de IPTU nem revenda que cubra (InfoSimples tem 10 slugs, todos restritos). A escala é por FORNECEDOR do sistema municipal: a fonte roteia por sistema
 * (`prefeitura_imovel`, lido do mapa `consultas.cnd_imovel_municipal.municipios`) para o Tributos
 * Web (Smarapd/SIL, ES), o CNDOnline de Belo Horizonte e a certidão anônima do DUC de São Paulo.
 * Município novo de um sistema já atendido é uma linha do mapa; sistema novo é um driver.
 *
 * 🔴 **O imóvel é identificado pela inscrição E pelo município do IMÓVEL, sem fallback para o
 * município do consultado.** Numeração de inscrição é local: o mesmo número em outra prefeitura é
 * outro imóvel, e cair no município do cadastro da pessoa entregaria a certidão de um imóvel que
 * ninguém pediu.
 *
 * 🔴 **Não grava em `certidoes`** (não é `FonteDocumentoVigente`): o registro canônico é um por
 * (usuário, documento da PESSOA, fonte), e duas certidões de dois imóveis do mesmo vendedor se
 * sobrescreveriam. O PDF da prefeitura continua sendo o comprovante da consulta.
 *
 * Gate em `advocacia.fontes_publicas_liberadas`, aberto em 28/11/2026. Cada cidade abre no mapa
 * `consultas.cnd_imovel_municipal.municipios` só depois de emissão real: hoje Vila Velha e Belo
 * Horizonte; Cariacica, São Paulo e Serra seguem `ativo=false`. Ainda sem entrada para o usuário
 * (fora da vitrine, sem campo de inscrição na tela, fora da API): a prevista é o R2.
 */
class CndImovelMunicipalFonte implements Fonte, FonteCoberturaAlvo, FonteDocumentoOficialDaOrigem
{
    public function chave(): string
    {
        return 'cnd_imovel_municipal';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'prefeitura_imovel';
    }

    public function slug(): string
    {
        return 'tributos-web/certidao-negativa-imovel';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        $municipio = $this->municipioDoAlvo($alvo);

        $sistema = $this->sistema($municipio);

        return [
            'inscricao' => (string) $this->identificador($municipio, $this->inscricao($alvo)),
            'inscricao_informada' => $this->inscricao($alvo),
            'sistema' => $sistema,
            'base_url' => (string) ($municipio['base_url'] ?? ''),
            'aba' => (string) ($municipio['aba'] ?? 'tabCertNegImovel'),
            // Betha: a prefeitura é uma entidade do servidor único do fornecedor (Barbacena = 668).
            'entidade' => (string) ($municipio['entidade'] ?? ''),
            'municipio' => (string) ($municipio['nome'] ?? ''),
            'uf' => strtoupper((string) ($municipio['uf'] ?? '')),
            // Tributos Web de Mogi das Cruzes, Itaquaquecetuba, Cariacica, Sertãozinho e Cubatão: a
            // prefeitura só acha o imóvel pelo PAR inscrição + CPF/CNPJ do dono (provado em
            // 30/11/2026). O documento consultado vai junto; o driver só o manda à prefeitura cuja
            // tela tem o campo. No R2 o alvo é o vendedor, que é quem consta no cadastro.
            'documento_proprietario' => preg_replace('/\D/', '', (string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? '')) ?? '',
        ];
    }

    /**
     * O documento do alvo diz QUEM pede; o bem é a inscrição. Nas cidades do Tributos Web com o campo
     * do dono, o documento também tem de ser o do proprietário no cadastro da prefeitura.
     */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * R$ 4,90 (26/11/2026), igual ao preço da tela em `advocacia.precos`, que é quem decide a
     * vitrine. A origem é gratuita; o custo nosso é o captcha de imagem (~US$ 0,0008 por tentativa).
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cnd_imovel_municipal', 4.90);
    }

    public function pronta(): bool
    {
        return in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        $municipio = $this->municipioDoAlvo($alvo);

        return $municipio !== null && $this->identificador($municipio, $this->inscricao($alvo)) !== null;
    }

    /**
     * Cidade escolhida na lista que esta certidão não cobre: desde 07/12/2026 a lista da tela é a
     * união com a da situação fiscal do imóvel (`App\Support\Consultas\CidadesImovel`), então há
     * cidade na lista sem certidão online (Itapecerica da Serra). Recusa antes de cobrar.
     */
    public function foraDeCobertura(array $alvo): ?string
    {
        if ($this->chavePrefeitura($alvo) === '' || $this->municipioDoAlvo($alvo) !== null) {
            return null;
        }

        return 'A certidão de débitos do imóvel ainda não é emitida online nesta cidade. Para ela há a '
            .'consulta da situação fiscal do imóvel (IPTU em aberto e dívida ativa).';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->inscricao($alvo) === '') {
            return 'A certidão de débitos do imóvel precisa da inscrição imobiliária (número do carnê do IPTU).';
        }

        $cidade = trim((string) ($alvo['municipio_imovel'] ?? ''));
        $uf = strtoupper(trim((string) ($alvo['uf_imovel'] ?? '')));

        $municipioAlvo = $this->municipioDoAlvo($alvo);

        if ($municipioAlvo !== null && $this->pedeCodigo($municipioAlvo)) {
            return 'A Prefeitura de '.$municipioAlvo['nome'].' pede o código do imóvel, o número do cadastro no carnê do IPTU, '
                .'só com números. A inscrição com pontos não serve nessa cidade.';
        }

        if ($municipioAlvo !== null && self::rotuloIdentificador($municipioAlvo) !== null) {
            return 'A Prefeitura de '.$municipioAlvo['nome'].' pede o número do carnê do IPTU ('
                .self::rotuloIdentificador($municipioAlvo).'), só com números.';
        }

        if ($this->chavePrefeitura($alvo) !== '') {
            return $municipioAlvo !== null
                ? 'A inscrição informada não tem o formato usado pela Prefeitura de '
                    .$municipioAlvo['nome'].'. Confira o número no carnê do IPTU.'
                : 'A certidão de débitos do imóvel ainda não é emitida para esta cidade. Os municípios atendidos estão na lista.';
        }

        if ($cidade === '' || $uf === '') {
            return 'A certidão de débitos do imóvel precisa do município e da UF onde fica o imóvel.';
        }

        $municipio = $this->municipioDoAlvo($alvo);

        if ($municipio !== null) {
            return 'A inscrição informada não tem o formato usado pela Prefeitura de '
                .$municipio['nome'].'. Confira o número no carnê do IPTU.';
        }

        return "A certidão de débitos do imóvel ainda não é emitida para {$cidade}/{$uf}. "
            .'Os municípios atendidos estão na vitrine da fonte.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $municipio = trim((string) ($raw['municipio'] ?? '')) ?: null;
        $uf = strtoupper(trim((string) ($raw['uf'] ?? ''))) ?: null;
        $inscricao = trim((string) ($raw['inscricao'] ?? '')) ?: null;

        if ($status === 'sucesso') {
            $emitida = (bool) ($raw['emitida'] ?? false);
            $tipo = $raw['status'] ?? null;

            return $this->bloco([
                // Estado da CONSULTA, como matrícula, inteiro teor e AVCB devolvem: a prefeitura
                // respondeu, com documento ou com recusa. O veredito do imóvel é `status`.
                'status_consulta' => 'SUCESSO',
                // Emitida sem tipo legível no PDF fica INDETERMINADO: "Negativa" por suposição
                // venderia uma regularidade que o documento talvez não afirme.
                'status' => $tipo ?? 'INDETERMINADO',
                'emitida' => $emitida,
                'inscricao_imobiliaria' => $inscricao,
                'municipio' => $municipio,
                'uf' => $uf,
                'certidao_codigo' => $raw['numero_certidao'] ?? null,
                'chave_autenticidade' => $raw['codigo_autenticidade'] ?? null,
                'emissao_data' => $raw['emissao_data'] ?? null,
                'data_validade' => $raw['data_validade'] ?? null,
                'mensagem' => $this->frase($tipo, $emitida, $municipio, (string) ($raw['mensagem'] ?? '')),
                // Lido e APAGADO pelo job depois de arquivar o PDF; nunca chega ao banco.
                'comprovante_bytes_base64' => $raw['certidao_pdf_base64'] ?? null,
                'comprovante_sha256' => $raw['certidao_pdf_sha256'] ?? null,
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_encontrado') {
            return $this->bloco([
                // 🔴 NÃO é Negativa: a prefeitura disse que não conhece a inscrição, não que o
                // imóvel está quite.
                'status_consulta' => 'NAO_ENCONTRADO',
                'status' => 'NAO_ENCONTRADA',
                'inscricao_imobiliaria' => $inscricao,
                'municipio' => $municipio,
                'uf' => $uf,
                'mensagem' => trim((string) ($raw['mensagem'] ?? ''))
                    ?: 'A prefeitura não encontrou imóvel com esta inscrição. Confira o número no carnê do IPTU.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status_consulta' => 'INDISPONIVEL',
                'status' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        return [];
    }

    /**
     * Município do IMÓVEL dentro da cobertura, ou `null`.
     *
     * @return array{nome: string, uf: string, sistema: string, base_url: string, aba?: string, entidade?: string}|null
     */
    public function municipioDoAlvo(array $alvo): ?array
    {
        // A tela, a API e o R2 escolhem a cidade numa lista fechada cujo valor É a chave do mapa
        // (`mg:belo-horizonte`). Município + UF por extenso ficam para alvos antigos.
        $chave = $this->chavePrefeitura($alvo);

        if ($chave === '') {
            $uf = strtolower(trim((string) ($alvo['uf_imovel'] ?? '')));
            $cidade = CndMunicipalDiretaFonte::normalizarCidade((string) ($alvo['municipio_imovel'] ?? ''));

            if ($uf === '' || $cidade === '') {
                return null;
            }

            $chave = $uf.':'.$cidade;
        }

        $municipio = config('consultas.cnd_imovel_municipal.municipios')[$chave] ?? null;

        return is_array($municipio)
            && ($municipio['base_url'] ?? '') !== ''
            && ($municipio['ativo'] ?? true) !== false
            ? $municipio
            : null;
    }

    /**
     * Opções da lista "Cidade do imóvel" (tela, API e R2): só cidades abertas e com endereço, a
     * mesma régua de `aplicavelPara()`. O valor é a chave do mapa; o rótulo, `Cidade/UF`, com o nome do
     * número que a prefeitura pede quando não é a inscrição (ver `rotuloIdentificador()`).
     *
     * @return list<array{valor: string, label: string}>
     */
    public static function opcoesPrefeitura(): array
    {
        $opcoes = [];

        foreach ((array) config('consultas.cnd_imovel_municipal.municipios', []) as $chave => $municipio) {
            if (! is_array($municipio)
                || ($municipio['nome'] ?? '') === ''
                || ($municipio['base_url'] ?? '') === ''
                || ($municipio['ativo'] ?? true) === false) {
                continue;
            }

            $opcoes[] = [
                'valor' => (string) $chave,
                'label' => $municipio['nome'].'/'.strtoupper((string) ($municipio['uf'] ?? ''))
                    .(self::rotuloIdentificador($municipio) !== null ? ' ('.self::rotuloIdentificador($municipio).')' : ''),
            ];
        }

        usort($opcoes, fn (array $a, array $b) => strcmp($a['label'], $b['label']));

        return $opcoes;
    }

    /**
     * Cobertura para a vitrine: `['ES' => ['Cariacica', 'Vila Velha']]`. Só entra município ativo e
     * com endereço, a mesma régua de `aplicavelPara()`.
     *
     * @return array<string, list<string>>
     */
    public static function coberturaPorUf(): array
    {
        $porUf = [];

        foreach ((array) config('consultas.cnd_imovel_municipal.municipios', []) as $municipio) {
            if (! is_array($municipio)
                || ($municipio['nome'] ?? '') === ''
                || ($municipio['base_url'] ?? '') === ''
                || ($municipio['ativo'] ?? true) === false) {
                continue;
            }

            $porUf[strtoupper(trim((string) ($municipio['uf'] ?? '')))][] = (string) $municipio['nome'];
        }

        foreach ($porUf as $uf => $cidades) {
            $cidades = array_values(array_unique($cidades));
            sort($cidades);
            $porUf[$uf] = $cidades;
        }

        ksort($porUf);

        return $porUf;
    }

    /**
     * Como a prefeitura chama o número que pede, quando não é a inscrição imobiliária. A matrícula do
     * IPTU (Niterói) tem o nome da do cartório: digitar a outra devolve a certidão de outro imóvel.
     */
    public static function rotuloIdentificador(array $municipio): ?string
    {
        return match ($municipio['identificador'] ?? null) {
            'codigo' => 'código do imóvel',
            'cadastro' => 'número do cadastro do IPTU',
            'matricula' => 'matrícula do IPTU, não a do cartório',
            'cartografico' => 'código cartográfico',
            'inscricao_fiscal' => 'inscrição fiscal do carnê, não a imobiliária',
            default => null,
        };
    }

    /** A prefeitura pede o código do imóvel, e não a inscrição (`'identificador' => 'codigo'` no mapa). */
    private function pedeCodigo(array $municipio): bool
    {
        return ($municipio['identificador'] ?? null) === 'codigo';
    }

    /** O número do imóvel pronto para a prefeitura: código ou inscrição; `null` quando não serve. */
    private function identificador(?array $municipio, string $numero): ?string
    {
        return $municipio !== null && $this->pedeCodigo($municipio)
            ? InscricaoImobiliaria::codigo($numero)
            : InscricaoImobiliaria::normalizar($this->sistema($municipio), $numero);
    }

    /** Sistema da prefeitura no mapa; o Tributos Web é o primeiro e o padrão das linhas antigas. */
    private function sistema(?array $municipio): string
    {
        return (string) ($municipio['sistema'] ?? 'tributos_web') ?: 'tributos_web';
    }

    /**
     * Inscrição como o contribuinte a lê no carnê. Formato varia por município (com ou sem pontos);
     * só se tiram espaços nas pontas e repetidos. ⚠️ Se o portal recusa a máscara, não foi medido.
     */
    /** Chave do mapa escolhida na lista (`mg:belo-horizonte`), ou vazio. */
    private function chavePrefeitura(array $alvo): string
    {
        return strtolower(trim((string) ($alvo['imovel_prefeitura'] ?? '')));
    }

    private function inscricao(array $alvo): string
    {
        return trim(preg_replace('/\s+/', ' ', (string) ($alvo['inscricao_imobiliaria'] ?? '')) ?? '');
    }

    private function frase(?string $tipo, bool $emitida, ?string $municipio, string $mensagemOrigem): string
    {
        $onde = $municipio !== null ? " na Prefeitura de {$municipio}" : ' na prefeitura';

        if (! $emitida && $tipo === 'Positiva') {
            return "A prefeitura recusou a certidão negativa do imóvel por débito{$onde}"
                .($mensagemOrigem !== '' ? ": {$mensagemOrigem}" : '.');
        }

        return match ($tipo) {
            'Negativa' => "Certidão negativa do imóvel{$onde}: não constam débitos do imóvel.",
            'Positiva com efeito de negativa' => "Certidão positiva com efeito de negativa do imóvel{$onde}: "
                .'há débitos com exigibilidade suspensa ou garantida.',
            'Positiva' => "Certidão positiva do imóvel{$onde}: constam débitos do imóvel.",
            default => "A prefeitura emitiu a certidão do imóvel{$onde}, mas o tipo não pôde ser lido no documento. Confira o PDF.",
        };
    }

    /** @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [
            $this->chave() => array_filter($dados, fn ($v) => $v !== null),
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
