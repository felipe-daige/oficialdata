<?php

namespace App\Services\Api;

/**
 * Certidão de Inteiro Teor de matrícula, emitida pelo registro de imóveis via RI Digital do ONR —
 * o mesmo conteúdo da visualização, **com fé pública**: assinada digitalmente pelo cartório e
 * oponível a terceiros.
 *
 * É a lenta e a cara das duas: ~4 h ÚTEIS contra minutos, e emolumento ~3,3× maior (R$ 76,98
 * medidos em Taquaritinga 1º RI, contra R$ 23,08 da visualização).
 *
 * O caminho próprio preserva a intenção antes do ato e reconcilia pelo mesmo identificador;
 * ausência de resposta ou de protocolo nunca autoriza outro pedido pago.
 *
 * Contrato próprio: `docs/provedores/onr/pedido-proprio-certidao-plano.md`.
 * Fonte: {@see \App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte}.
 */
class EspecificacaoRegistradoresCertidao extends EspecificacaoRiDigital
{
    public function slug(): string
    {
        return 'certidao-inteiro-teor';
    }

    public function chaveFonte(): ?string
    {
        return 'registradores_certidao';
    }

    public function nome(): string
    {
        return 'Certidão de Inteiro Teor';
    }

    public function resumo(): string
    {
        return 'A certidão de inteiro teor da matrícula, com fé pública e assinatura digital do cartório.';
    }

    public function estado(): string
    {
        return self::BETA;
    }

    public function integravel(): bool
    {
        return true;
    }

    protected function artigoNome(): string
    {
        return 'a certidão';
    }

    public function descricao(): array
    {
        return [
            'Solicita ao registro de imóveis a certidão de inteiro teor da matrícula e devolve o PDF '
                .'oficial, assinado digitalmente pelo oficial do registro. É o documento com FÉ PÚBLICA: '
                .'oponível a terceiros, aceito para instruir processo, registrar ato e fechar negócio.',
            'O conteúdo é o mesmo da Visualização de Matrícula — titular, ônus, penhoras, cadeia de atos. '
                .'O que se paga a mais é a assinatura do cartório e o valor jurídico que ela carrega. Se o '
                .'seu caso é decisão interna ou triagem, a visualização entrega o mesmo texto em minutos e '
                .'por uma fração do preço.',
            '🔴 É ASSÍNCRONA e o prazo corre em HORAS ÚTEIS do cartório ('
                .$this->expedienteRotulo().'). A resposta imediata é o protocolo; o documento chega depois. '
                .'Pedido de sexta à tarde sai na segunda.',
        ];
    }

    public function parametros(): array
    {
        return array_merge($this->parametrosDoImovel(), [
            [
                'nome' => 'imovel_finalidade',
                'tipo' => 'integer',
                'obrigatorio' => false,
                'descricao' => 'Declaração ao cartório: 1 = avaliação de crédito ou solvência; '
                    .'2 = investigação jurídica sobre o imóvel (padrão); '
                    .'3 = o solicitante é titular de direito real sobre o imóvel.',
                'exemplo' => 2,
            ],
            [
                // 🔴 Campo DIFERENTE do `imovel_finalidade` acima — e é o que faltou no relatório de
                // 29/10/2026 (lote recusado em `pesquisa-previa-bens`): o cliente mandou
                // `imovel_finalidade` certo e levou `422` porque a spec nunca publicou `finalidade`,
                // que o cadastro de PF nova exige
                // ({@see \App\Http\Controllers\Api\V1\ExecutarConsultaController}). É campo de
                // LGPD, texto livre, e não vira campo de alvo
                // ({@see \App\Support\Api\CamposDeAlvo::PROPRIOS}).
                'nome' => 'finalidade',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => 'Motivo da consulta, em texto livre. **Obrigatória (mínimo 10 caracteres) quando '
                    .'`cpf_cnpj` é um CPF que ainda não está no seu cadastro**: cadastrar uma pessoa física exige '
                    .'finalidade declarada, e a chamada sem ela é recusada com `422`, sem cobrança. Para CNPJ, e '
                    .'para CPF já cadastrado, é opcional. Não confundir com `imovel_finalidade`, que é a '
                    .'declaração ao cartório.',
                'exemplo' => 'Instrução de ação de usucapião do imóvel matriculado',
            ],
        ]);
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`EM_EMISSAO` enquanto o cartório processa, `SUCESSO` quando o PDF chega, `INDISPONIVEL` quando o pedido foi aceito sem protocolo (caso em que o valor volta integralmente).'],
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`Emitida` no documento entregue. É o estado do DOCUMENTO, não um veredito sobre o imóvel — inteiro teor não é certidão negativa.', 'nulo' => true],
            ['caminho' => 'identificadores.numero_pedido', 'tipo' => 'string', 'descricao' => 'Protocolo no cartório. Acompanhe o protocolo da nossa API por GET; não repita o pedido para obter o documento.', 'nulo' => true],
            ['caminho' => 'previsao_entrega_em', 'tipo' => 'string (ISO 8601)', 'descricao' => 'Quando o documento deve estar pronto, já calculado em horas ÚTEIS do expediente do cartório.', 'nulo' => true],
            ['caminho' => 'medicao_entrega', 'tipo' => 'object', 'descricao' => 'No GET concluído pelo robô próprio: pdf_validado_em (ISO 8601), segundos_desde_inicio_pedido, segundos_desde_protocolo_confirmado (pode ser null), ultima_conferencia_sem_pdf_em (quando houver) e intervalo_conferencia_segundos = 30. Mede quando encontramos o PDF válido; não afirma o instante exato de emissão. Fila, duração da leitura e intervalo acrescentam atraso.', 'nulo' => true],
            ['caminho' => 'documento_url', 'tipo' => 'string (URL)', 'descricao' => '🔴 A ENTREGA. Aponta para o nosso arquivo, autentica com o mesmo Bearer e NÃO expira. A URL da origem morre em 7 dias.', 'nulo' => true],
            ['caminho' => 'certidao_codigo', 'tipo' => 'string', 'descricao' => 'Código do validador de assinatura do serviço de registro de imóveis, impresso na camada de texto do PDF. É por ele que um terceiro confere a autenticidade.', 'nulo' => true],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela: no `EM_EMISSAO` traz protocolo, prazo e previsão; no `SUCESSO`, a confirmação de fé pública.'],
            ['caminho' => 'site_receipts[]', 'tipo' => 'array<string>', 'descricao' => '⚠️ URL do PDF NA ORIGEM. Expira em 7 dias — conferência e auditoria, não o seu link.'],
        ];
    }

    /**
     * Mesmo exemplo da irmã, e pelo mesmo motivo: endereça pelo TRIO (cartório + município + UF),
     * o caminho que não depende da nossa base de serventias estar carregada. Os outros três
     * (`imovel_cns`, CNM, cidade de serventia única) estão na descrição dos parâmetros e na nota
     * "Quatro maneiras de endereçar".
     *
     * 🔴 `cpf_cnpj` precisa ser um CNPJ com DV válido: o exemplo anterior (`12345678000190`) era
     * recusado pelo nosso próprio `Cnpj::valido()`, e quem copiava a doc levava `422`.
     */
    public function exemploRequisicao(): array
    {
        return [
            'cpf_cnpj' => '19131243000197',
            'imovel_matricula' => '21916',
            'imovel_cartorio' => 1,
            'imovel_municipio' => 'Taquaritinga',
            'imovel_uf' => 'SP',
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'code' => 202,
            'code_message' => 'Consulta aceita.',
            'header' => ['billable' => true, 'price' => 96.83, 'api_version' => 'v1'],
            'data_count' => 1,
            'data' => [[
                'protocolo' => '4712',
                'estado' => 'processando',
                'consultar_em' => '/v1/consultas/4712',
                'intervalo_consulta_segundos' => 10,
            ]],
            'site_receipts' => [],
            'errors' => [],
        ];
    }

    public function notas(): array
    {
        return array_merge([
            [
                'titulo' => 'São HORAS ÚTEIS do cartório, não horas de relógio',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O robô próprio confere o pedido no portal a cada 30 segundos corridos, inclusive fora '
                        .'do expediente, sem depender de e-mail. A fila pode acrescentar espera. O prazo de emissão '
                        .'do cartório continua em horas úteis. Após a entrega, `medicao_entrega` informa o tempo observado até o PDF válido.',
                    'O prazo publicado é de cerca de '.$this->prazoHorasRotulo().', e ele corre apenas dentro '
                        .'do expediente da serventia ('.$this->expedienteRotulo().'). Um pedido feito às 15h '
                        .'de sexta não vence às 19h — vence na segunda de manhã.',
                    '`previsao_entrega_em` já vem com essa conta feita, em ISO-8601. Use esse campo para '
                        .'prometer prazo ao seu usuário final, nunca uma soma de horas sua.',
                    'O prazo é do cartório, e a fila dele não é nossa para administrar. Alguns entregam em '
                        .'minutos; outros usam o prazo inteiro.',
                ],
            ],
            [
                'titulo' => 'Enquanto processa, a origem responde "nada aqui" — e isso é normal',
                'nivel' => 'critico',
                'paragrafos' => [
                    'Durante toda a fila do cartório, a rota de download da origem devolve o pedido como '
                        .'"Em Aberto". Isso NÃO é erro nem ausência de documento: é a certidão ainda sendo '
                        .'emitida.',
                    'Nós tratamos isso como "ainda processando" e continuamos verificando sozinhos, com '
                        .'intervalo crescente, até '.(int) config('consultas.registradores.certidao_max_verificacoes', 24)
                        .' vezes. Você não precisa fazer nada: `GET /v1/consultas/{protocolo}` responde `202` '
                        .'nesse período.',
                    '🔴 Não reenvie o pedido por causa disso. Um segundo pedido da mesma matrícula é '
                        .'recusado pelo cartório, e a recusa é faturada pela origem.',
                ],
            ],
            [
                'titulo' => 'Pedido incerto é acompanhado sem repetir a emissão',
                'nivel' => 'critico',
                'paragrafos' => [
                    'A intenção da compra é gravada antes do envio ao cartório. Se a resposta se perder, '
                        .'o sistema confere o mesmo ato e recupera o protocolo quando houver prova.',
                    'Enquanto o ato estiver incerto, ele não será repetido. Ausência de protocolo '
                        .'não significa ausência de cobrança; a operação poderá exigir conferência humana.',
                    'Guarde o protocolo da nossa API e acompanhe por GET. Ao reenviar a mesma compra, '
                        .'confira o histórico antes de reenviar.',
                ],
            ],
        ], $this->notasDoRiDigital(), [
            [
                'titulo' => 'Inteiro teor não é certidão negativa',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Esta certidão reproduz o que está registrado na matrícula. Ela não afirma que o imóvel '
                        .'está livre de ônus nem que o titular nada deve — quem lê o conteúdo e conclui é '
                        .'você.',
                    'Por isso não existe `nada_consta` nesta resposta. `status: Emitida` significa que o '
                        .'documento saiu, não que ele é favorável.',
                ],
            ],
            [
                'titulo' => 'A validade do documento não é medida por nós',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A certidão tem prazo de validade declarado pelo cartório, mas ele está na camada de '
                        .'imagem do PDF — não sai em campo estruturado. Nós não o extraímos, e por isso esta '
                        .'API não entra no nosso alerta de vencimento de certidões.',
                    'Preferimos não devolver campo nenhum a devolver uma data chutada: alerta na data errada '
                        .'sobre um documento de fé pública é pior que alerta nenhum. Confira a validade no '
                        .'próprio PDF.',
                ],
            ],
        ]);
    }

    /** "das 9h às 16h, de segunda a sexta" — lido do MESMO expediente que calcula a previsão. */
    private function expedienteRotulo(): string
    {
        $expediente = (array) config('consultas.registradores.expediente', []);

        $inicio = (string) ($expediente['inicio'] ?? '09:00');
        $fim = (string) ($expediente['fim'] ?? '16:00');

        return 'das '.str_replace(':', 'h', $inicio).' às '.str_replace(':', 'h', $fim)
            .', de segunda a sexta';
    }

    /** "4 horas úteis" — do mesmo config que a fonte usa para prometer o prazo. */
    private function prazoHorasRotulo(): string
    {
        $minutos = (int) config('consultas.registradores.certidao_prazo_entrega_minutos', 240);
        $horas = max(1, (int) round($minutos / 60));

        return $horas.($horas === 1 ? ' hora útil' : ' horas úteis');
    }
}
