<?php

namespace App\Services\Api;

use App\Services\Consultas\Fontes\Advocacia\CndMunicipalDiretaFonte;

/**
 * CND Municipal pelo sistema da PRÓPRIA prefeitura (WebCidadão / Memory Informática).
 *
 * 🔴 **Existe para o município que o provedor não cobre.** A `cnd_municipal` revendida atende 72
 * prefeituras; fora dessa lista o cliente não tinha caminho nenhum. Piumhi/MG entrou quando um
 * cliente pediu, e as duas listas são disjuntas por construção.
 *
 * Município novo aqui é UMA LINHA de config, não classe nova — desde que a prefeitura rode
 * WebCidadão, que é o mesmo sistema em dezenas de cidades. É o que torna esta API interessante de
 * vender: a cobertura cresce sem obra.
 *
 * Contrato medido e armadilhas: `docs/plataforma/camada-consultas/webcidadao.md`.
 */
class EspecificacaoCndMunicipalDireta extends EspecificacaoApiBase
{
    public function slug(): string
    {
        return 'cnd-municipal-direta';
    }

    /**
     * ✅ **ABERTA a cliente em 2026-11-09**, com a cobertura de UM município — e é isso que a página
     * precisa dizer em voz alta.
     *
     * As duas metades da prova, porque nenhuma das duas sozinha bastava:
     *
     * 1. **A porta**, medida hoje com o alvo próprio (CNPJ da OficialData): `200` em 63,6 s, parser
     *    rodando, desfecho `nao_encontrado` com a mensagem da origem "CNPJ NÃO LOCALIZADO – PROCURE
     *    A PREFEITURA". Isso é resposta, não falha: a empresa não tem cadastro em Piumhi. R$ 0,00 de
     *    custo — nem o solver foi consumido.
     * 2. **A emissão**, que alvo próprio NÃO consegue provar nesta fonte: só emite documento quem tem
     *    cadastro NAQUELE município. A prova é a de 2026-08-27, em produção, com uma empresa de
     *    Piumhi — certidões 50423 e 50424, PDF real da prefeitura, validade de 60 dias (ver o log de
     *    `docs/plataforma/camada-consultas/webcidadao.md`). Pedir um alvo de Piumhi para repetir hoje
     *    seria consultar terceiro, que é justamente o que a regra do alvo próprio proíbe.
     *
     * 🔴 **Cobertura = Piumhi/MG, e só.** Município fora da lista é recusado na entrada, sem cobrar
     * ({@see CndMunicipalDiretaFonte::coberturaPorUf()}), e o parâmetro `municipio` é obrigatório
     * justamente para que ninguém receba a certidão da cidade errada. Cidade nova é uma linha de
     * config depois do smoke dela — não desenvolvimento.
     */
    public function integravel(): bool
    {
        return true;
    }

    public function chaveFonte(): ?string
    {
        return 'cnd_municipal_direta';
    }

    public function nome(): string
    {
        return 'CND Municipal: direto na prefeitura';
    }

    public function versao(): string
    {
        return 'v1';
    }

    public function resumo(): string
    {
        return 'Certidão de débitos municipais emitida no sistema da própria prefeitura, com PDF e chave de autenticidade.';
    }

    public function descricao(): array
    {
        return [
            'Emite a certidão de débitos de um CPF ou CNPJ direto no sistema da prefeitura, sem '
                .'intermediário. O documento é da ORIGEM: PDF com número de controle, chave de '
                .'autenticidade e QR de validação no portal municipal.',
            'A origem é pública e gratuita. O preço cobre a automação do formulário, a resolução do '
                .'captcha, o parsing do PDF e o arquivamento, não o dado.',
            '🔴 A cobertura é a lista abaixo, e só ela. Cada município é uma instalação diferente do '
                .'mesmo sistema, e só entra na lista depois de medido de ponta a ponta.',
        ];
    }

    protected function jurisdicao(): array
    {
        return array_keys(CndMunicipalDiretaFonte::coberturaPorUf());
    }

    protected function nomeOrgao(): string
    {
        return 'Prefeituras municipais (WebCidadão)';
    }

    public function parametros(): array
    {
        return $this->comDocumentoOficial([
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) do contribuinte. Com ou sem máscara.',
                'exemplo' => '12345678000190',
            ],
            [
                'nome' => 'municipio',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Município da certidão. Precisa estar na cobertura publicada, fora dela a '
                    .'consulta é recusada sem cobrar, em vez de emitir a certidão de outra cidade.',
                'exemplo' => 'Piumhi',
            ],
            [
                'nome' => 'uf',
                'tipo' => 'string(2)',
                'obrigatorio' => true,
                'descricao' => 'UF do município. Desambigua os homônimos, que em nome de cidade brasileira são a regra.',
                'exemplo' => 'MG',
            ],
        ], 'o PDF da certidão emitido pela prefeitura');
    }

    public function camposResposta(): array
    {
        return $this->comDocumentoUrl([
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => 'Veredito lido do documento emitido: negativa, positiva com efeito de negativa, ou positiva.'],
            ['caminho' => 'tipo_documento', 'tipo' => 'string', 'descricao' => 'O que a prefeitura de fato emitiu. Nem toda origem emite "negativa", algumas só têm "positiva com efeitos de negativa".'],
            ['caminho' => 'contribuinte', 'tipo' => 'string', 'descricao' => 'Nome do contribuinte como consta no cadastro municipal. Pode divergir do seu, confira antes de arquivar.', 'nulo' => true],
            ['caminho' => 'endereco', 'tipo' => 'string', 'descricao' => 'Endereço no cadastro municipal, quando o PDF traz.', 'nulo' => true],
            ['caminho' => 'certidao_codigo', 'tipo' => 'string', 'descricao' => 'Número de controle da certidão.', 'nulo' => true],
            ['caminho' => 'chave_autenticidade', 'tipo' => 'string', 'descricao' => 'Chave que valida o documento no portal da prefeitura. É a prova de autenticidade, e volta no corpo, não só dentro do PDF.', 'nulo' => true],
            ['caminho' => 'url_validacao', 'tipo' => 'string', 'descricao' => 'Endereço onde a chave é conferida.', 'nulo' => true],
            ['caminho' => 'emissao_data', 'tipo' => 'date', 'descricao' => 'Emissão, em ISO-8601.', 'nulo' => true],
            ['caminho' => 'data_validade', 'tipo' => 'date', 'descricao' => 'Validade declarada no documento, em ISO-8601. É o que alimenta o alerta de vencimento.', 'nulo' => true],
            ['caminho' => 'municipio', 'tipo' => 'string', 'descricao' => 'Município que emitiu.'],
            ['caminho' => 'uf', 'tipo' => 'string(2)', 'descricao' => 'UF do município emissor.'],
            ['caminho' => 'consultado_em', 'tipo' => 'datetime', 'descricao' => 'Quando nós consultamos a origem, em ISO-8601.'],
        ]);
    }

    public function exemploRequisicao(): array
    {
        return [
            'cpf_cnpj' => '12345678000190',
            'municipio' => 'Piumhi',
            'uf' => 'MG',
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'status' => 'Negativa',
            'tipo_documento' => 'Certidão Negativa de Débitos',
            'contribuinte' => 'EMPRESA EXEMPLO LTDA',
            'certidao_codigo' => '2026/0001234',
            'chave_autenticidade' => 'A1B2C3D4E5',
            'emissao_data' => '2026-08-28',
            'data_validade' => '2026-11-26',
            'municipio' => 'Piumhi',
            'uf' => 'MG',
            'consultado_em' => '2026-08-28T09:14:02-03:00',
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'Cobertura é lista fechada, e cresce por município',
                'nivel' => 'critico',
                'paragrafos' => [
                    'Esta API não atende "qualquer prefeitura". Ela atende as instalações de WebCidadão que '
                        .'foram medidas de ponta a ponta, uma a uma, a lista está publicada nesta página.',
                    'Município fora da lista é recusado ANTES de qualquer cobrança. Nunca substituímos por '
                        .'cidade vizinha: uma certidão da prefeitura errada é um documento válido e inútil.',
                    'Precisa de uma cidade que não está aqui? Fale com a gente. Se ela roda WebCidadão, entrar '
                        .'é configuração, não desenvolvimento.',
                ],
            ],
            [
                'titulo' => 'O comprovante é da prefeitura, não nosso',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Diferente das fontes que só raspam tela, aqui a origem EMITE documento de verdade. O que '
                        .'você recebe é o PDF dela, com número de controle e chave conferível no portal '
                        .'municipal, e é isso que o torna oponível a terceiro.',
                    'Guarde `chave_autenticidade` junto com o arquivo. É por ela que qualquer um confirma que '
                        .'o documento não foi adulterado.',
                ],
            ],
            [
                'titulo' => 'Captcha não resolvido não é "nada consta"',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'O formulário é protegido por reCAPTCHA e cada consulta gasta uma resolução paga nossa. '
                        .'Quando ela falha, a resposta é indisponibilidade e o pedido é retentável: nunca '
                        .'sucesso com resultado vazio.',
                    'Isso importa para quem integra: um "não achamos débito" que na verdade era captcha '
                        .'quebrado viraria certidão negativa fabricada. Por isso o caminho falha fechado.',
                ],
            ],
        ];
    }
}
