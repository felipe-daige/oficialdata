<?php

namespace App\Services\Api;

/**
 * CDT — Certidão de Débitos Tributários da SEFAZ-MG, direto na origem.
 *
 * 🔴 **Não é RPA.** O portal exige LOGIN, e o login é o certificado digital A1 no handshake TLS
 * (mTLS). Depois de autenticado, o fluxo inteiro fecha em HTTP: a consulta é um `GET` que já
 * devolve o PDF em base64. O RPA chegou a ser montado para este alvo e foi descartado.
 *
 * 🔴 **Os dois caminhos pela InfoSimples estão fechados** (`620` faturado no GOV.BR, `604` na cifra
 * de parâmetros deles). Esta é a única forma de vender a CND estadual de Minas hoje.
 *
 * Medição fim a fim: `docs/plataforma/camada-consultas/sefaz-mg-cdt.md`.
 */
class EspecificacaoCndEstadualDiretaMg extends EspecificacaoApiBase
{
    public function slug(): string
    {
        return 'cnd-estadual-mg';
    }

    public function chaveFonte(): ?string
    {
        return 'cnd_estadual_direta_mg';
    }

    public function nome(): string
    {
        return 'CND Estadual — Minas Gerais';
    }

    public function resumo(): string
    {
        return 'Certidão de Débitos Tributários da SEFAZ-MG para CPF ou CNPJ, com o PDF oficial do estado.';
    }

    public function descricao(): array
    {
        return [
            'Emite a CDT — Certidão de Débitos Tributários — da Secretaria de Fazenda de Minas Gerais '
                .'para pessoa física ou jurídica, e devolve o PDF oficial junto com o veredito já lido.',
            'A origem é pública e gratuita, mas exige autenticação por certificado digital. Quem entra no '
                .'portal é a NOSSA credencial — você não precisa ter, nem enviar, certificado nenhum.',
            'É o caminho que existe: a mesma certidão pelos dois endpoints do provedor está indisponível.',
        ];
    }

    protected function jurisdicao(): array
    {
        return ['MG'];
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) do contribuinte. Com ou sem máscara.',
                'exemplo' => '12345678000190',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => 'Veredito lido do documento: negativa, positiva com efeito de negativa, ou positiva.'],
            ['caminho' => 'tipo_documento', 'tipo' => 'string', 'descricao' => 'O que a SEFAZ de fato emitiu — a certidão pode sair como "positiva com efeitos de negativa", que não é a mesma coisa que negativa.'],
            ['caminho' => 'contribuinte', 'tipo' => 'string', 'descricao' => 'Nome como consta no cadastro estadual.', 'nulo' => true],
            ['caminho' => 'inscricao_estadual', 'tipo' => 'string', 'descricao' => 'Inscrição estadual do contribuinte, quando existe. Ausência não é erro: PF e empresa sem IE em MG simplesmente não têm.', 'nulo' => true],
            ['caminho' => 'debitos', 'tipo' => 'array', 'descricao' => 'Débitos discriminados, quando a certidão é positiva.', 'nulo' => true],
            ['caminho' => 'certidao_codigo', 'tipo' => 'string', 'descricao' => 'Código de controle para conferência no portal da SEFAZ.', 'nulo' => true],
            ['caminho' => 'emissao_data', 'tipo' => 'date', 'descricao' => 'Emissão, em ISO-8601.', 'nulo' => true],
            ['caminho' => 'data_validade', 'tipo' => 'date', 'descricao' => 'Validade declarada, em ISO-8601.', 'nulo' => true],
            ['caminho' => 'uf', 'tipo' => 'string(2)', 'descricao' => 'Sempre `MG` — esta API é de um estado só.'],
            ['caminho' => 'consultado_em', 'tipo' => 'datetime', 'descricao' => 'Quando consultamos a origem, em ISO-8601.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '12345678000190'];
    }

    public function exemploResposta(): array
    {
        return [
            'status' => 'Negativa',
            'tipo_documento' => 'Certidão de Débitos Tributários Negativa',
            'contribuinte' => 'EMPRESA EXEMPLO LTDA',
            'inscricao_estadual' => '0011234560012',
            'certidao_codigo' => '2026000123456',
            'emissao_data' => '2026-08-28',
            'data_validade' => '2026-10-27',
            'uf' => 'MG',
            'consultado_em' => '2026-08-28T09:20:41-03:00',
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'Um estado só, e de propósito',
                'nivel' => 'critico',
                'paragrafos' => [
                    'Esta API é Minas Gerais. Não existe parâmetro de UF, e não existe fallback para outro '
                        .'estado: cada SEFAZ é um sistema diferente, com login diferente.',
                    'CND estadual de outras UFs sai pelo caminho revendido, que é outro produto no catálogo.',
                ],
            ],
            [
                'titulo' => '"Positiva com efeitos de negativa" não é negativa',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Existe débito, e ele está com exigibilidade suspensa — parcelado, garantido ou discutido. '
                        .'O documento serve para quase tudo que uma negativa serve, mas o texto é outro e há '
                        .'contratante que recusa.',
                    'Por isso `status` e `tipo_documento` são campos separados. Ler só o primeiro perde a '
                        .'distinção que decide se o edital aceita.',
                ],
            ],
            [
                'titulo' => 'O certificado é nosso, não seu',
                'nivel' => 'info',
                'paragrafos' => [
                    'O acesso ao portal é feito com o certificado A1 da OficialData no handshake TLS. Você não '
                        .'envia certificado, não configura mTLS e não precisa ter procuração eletrônica.',
                    'O que isso significa na prática: a disponibilidade desta fonte depende da validade do '
                        .'NOSSO certificado. Ele expirar é indisponibilidade, e é retentável.',
                ],
            ],
        ];
    }
}
