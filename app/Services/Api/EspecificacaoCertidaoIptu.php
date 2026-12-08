<?php

namespace App\Services\Api;

use App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte;

/**
 * Certidão de débitos de IPTU do imóvel, emitida pela prefeitura pela inscrição imobiliária
 * (28/11/2026). Robôs próprios por sistema municipal (`prefeitura_imovel`): caminho NOSSO, faixa
 * própria de preço, com a taxa do documento oficial quando o PDF é pedido.
 *
 * Esta é a API GERAL: a cidade vai em `imovel_prefeitura`, um dos valores da lista publicada (a
 * chave do mapa `consultas.cnd_imovel_municipal.municipios`). Cada cidade tem também o endpoint
 * próprio, com a cidade fixada na rota ({@see EspecificacaoCertidaoIptuPorCidade}); a geral é a
 * spec canônica da chave `cnd_imovel_municipal` no catálogo.
 *
 * 🔴 Cidade só abre na API aberta no mapa (`ativo`, que já exige emissão real) **e** provada pela
 * API: chave em `api.cnd_imovel_cidades_provadas`. Contrato das origens:
 * `docs/provedores/prefeituras/README.md`.
 */
class EspecificacaoCertidaoIptu extends EspecificacaoApiBase
{
    public function slug(): string
    {
        return 'certidao-iptu';
    }

    public function chaveFonte(): ?string
    {
        return 'cnd_imovel_municipal';
    }

    public function nome(): string
    {
        return 'Certidão de IPTU do imóvel';
    }

    public function resumo(): string
    {
        return 'Certidão de débitos de IPTU de um imóvel, emitida pela prefeitura a partir da inscrição imobiliária, com o PDF oficial.';
    }

    public function descricao(): array
    {
        return [
            'Emite a certidão de débitos de IPTU de um imóvel no sistema da própria prefeitura, pela '
                .'inscrição imobiliária do carnê. O documento é da prefeitura: número, validade e, '
                .'onde existe, o código de autenticidade.',
            'A prefeitura emite de graça. O preço cobre a automação do formulário, o captcha, a leitura '
                .'do documento e o arquivamento.',
            'A cobertura é a lista de cidades publicada aqui. Cada cidade tem também um endpoint próprio, '
                .'com a cidade fixada na rota.',
        ];
    }

    public function integravel(): bool
    {
        foreach ((array) config('api.cnd_imovel_cidades_provadas', []) as $chave) {
            if (self::cidadeAberta((string) $chave)) {
                return true;
            }
        }

        return false;
    }

    public function estado(): string
    {
        return $this->integravel() ? self::BETA : self::EM_CONSTRUCAO;
    }

    protected function jurisdicao(): array
    {
        return array_keys(CndImovelMunicipalFonte::coberturaPorUf());
    }

    protected function nomeOrgao(): string
    {
        return 'Prefeituras municipais';
    }

    public function parametros(): array
    {
        return $this->comDocumentoOficial([
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'CPF ou CNPJ a quem a consulta fica associada no seu cadastro (o comprador, o '
                    .'dono ou o interessado). Não é enviado à prefeitura: a certidão é do imóvel.',
                'exemplo' => '12345678000190',
            ],
            $this->parametroCidade(),
            $this->parametroInscricao(),
        ], 'o PDF da certidão emitido pela prefeitura');
    }

    public function camposResposta(): array
    {
        return $this->comDocumentoUrl([
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => 'Estado da CONSULTA, igual ao das outras APIs do imóvel: `SUCESSO` quando a prefeitura respondeu (com certidão ou com recusa), `NAO_ENCONTRADO` quando ela não conhece a inscrição, `INDISPONIVEL` fora da cobertura. O veredito do imóvel é `status`.'],
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => 'Negativa, Positiva com efeito de negativa ou Positiva, lido do documento. NAO_ENCONTRADA quando a prefeitura não conhece a inscrição.'],
            ['caminho' => 'emitida', 'tipo' => 'boolean', 'descricao' => 'Se a prefeitura emitiu documento. Há prefeitura que, com débito, recusa a emissão em vez de emitir positiva: aí volta `Positiva` com `emitida` falso e a frase dela em `mensagem`.'],
            ['caminho' => 'inscricao_imobiliaria', 'tipo' => 'string', 'descricao' => 'A inscrição como foi informada.'],
            ['caminho' => 'certidao_codigo', 'tipo' => 'string', 'descricao' => 'Número da certidão.', 'nulo' => true],
            ['caminho' => 'chave_autenticidade', 'tipo' => 'string', 'descricao' => 'Código de controle ou autenticidade, quando a prefeitura emite um.', 'nulo' => true],
            ['caminho' => 'emissao_data', 'tipo' => 'date', 'descricao' => 'Emissão, como impressa no documento.', 'nulo' => true],
            ['caminho' => 'data_validade', 'tipo' => 'date', 'descricao' => 'Validade declarada no documento.', 'nulo' => true],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'O veredito em uma frase, com a frase da prefeitura quando ela recusa.'],
            ['caminho' => 'municipio', 'tipo' => 'string', 'descricao' => 'Município que emitiu.'],
            ['caminho' => 'uf', 'tipo' => 'string(2)', 'descricao' => 'UF do município.'],
            ['caminho' => 'consultado_em', 'tipo' => 'datetime', 'descricao' => 'Quando nós consultamos a prefeitura, em ISO-8601.'],
        ]);
    }

    public function exemploRequisicao(): array
    {
        return [
            'cpf_cnpj' => '12345678000190',
            'imovel_prefeitura' => 'mg:belo-horizonte',
            'inscricao_imobiliaria' => '122085 005 0018',
            'documento_oficial' => true,
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'status_consulta' => 'SUCESSO',
            'status' => 'Negativa',
            'emitida' => true,
            'inscricao_imobiliaria' => '122085 005 0018',
            'certidao_codigo' => '40206248',
            'chave_autenticidade' => 'A1B2C3D4E5F6',
            'emissao_data' => '28/11/2026',
            'data_validade' => '28/12/2026',
            'mensagem' => 'Certidão negativa do imóvel na Prefeitura de Belo Horizonte: não constam débitos do imóvel.',
            'municipio' => 'Belo Horizonte',
            'uf' => 'MG',
            'consultado_em' => '2026-11-28T10:14:02-03:00',
            'documento_url' => 'https://api.oficialdata.com.br/v1/consultas/4711/documento',
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'Cobertura é lista fechada, e cresce por cidade',
                'nivel' => 'critico',
                'paragrafos' => [
                    'Cada cidade só entra depois de uma emissão real de ponta a ponta. Cidade fora da lista '
                        .'é recusada antes de qualquer cobrança.',
                    'A inscrição é a do carnê do IPTU, no formato daquela prefeitura. Formato impossível é '
                        .'recusado sem cobrar; inscrição bem formada que a prefeitura não conhece volta '
                        .'NAO_ENCONTRADA, e isso é resposta.',
                ],
            ],
            [
                'titulo' => 'Débito nem sempre vira documento',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Algumas prefeituras emitem certidão positiva; outras recusam a emissão quando há débito. '
                        .'Nos dois casos `status` é Positiva. Confira `emitida` e `mensagem` antes de arquivar.',
                ],
            ],
        ];
    }

    /** Aberta no mapa (`ativo`, que exige emissão real) e provada pela API. */
    public static function cidadeProvada(string $chave): bool
    {
        return self::cidadeAberta($chave)
            && in_array($chave, (array) config('api.cnd_imovel_cidades_provadas', []), true);
    }

    protected static function cidadeAberta(string $chave): bool
    {
        return in_array($chave, array_column(CndImovelMunicipalFonte::opcoesPrefeitura(), 'valor'), true);
    }

    /** @return array<string, mixed> */
    protected function parametroCidade(): array
    {
        $opcoes = CndImovelMunicipalFonte::opcoesPrefeitura();

        return [
            'nome' => 'imovel_prefeitura',
            'tipo' => 'string',
            'obrigatorio' => true,
            'descricao' => 'Cidade do imóvel, um destes valores: '
                .(implode(', ', array_map(fn (array $o) => "`{$o['valor']}` ({$o['label']})", $opcoes)) ?: 'nenhuma cidade aberta ainda')
                .'. Fora da lista a consulta é recusada sem cobrar.',
            'exemplo' => 'mg:belo-horizonte',
        ];
    }

    /** @return array<string, mixed> */
    protected function parametroInscricao(): array
    {
        return [
            'nome' => 'inscricao_imobiliaria',
            'tipo' => 'string',
            'obrigatorio' => true,
            'descricao' => 'Inscrição imobiliária como está no carnê do IPTU (com ou sem pontos). Em Belo '
                .'Horizonte é o índice cadastral; em São Paulo, o SQL. Quando a lista traz outro '
                .'nome ao lado da cidade (código do imóvel, número do cadastro do IPTU, matrícula do IPTU), vai esse número, só com dígitos.',
            'exemplo' => '122085 005 0018',
        ];
    }
}
