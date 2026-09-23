<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteCertidaoDireta;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Contracts\FonteEtapa2Processando;
use App\Support\Documento;
use Illuminate\Support\Facades\Log;

/**
 * Certidões do **eproc** conferidas POR NÓS — caminho de execução das três que ainda protocolam
 * pela revenda (`certidao_tjsp`, `certidao_tjsp_civel_2grau`, `certidao_tjsp_criminal_eproc`).
 *
 * 🔴 **Esta família CONFERE e não PROTOCOLA, e a assimetria é o desenho, não uma etapa faltando.**
 * Baixar a certidão em `certidoes.tjsp.jus.br/certidao/download` é HTTP puro: quem tem o número do
 * pedido e o documento do titular recebe o PDF, sem login — medido em 2026-09-18 nos TRÊS pedidos
 * que a revenda protocolou (2502822 · 2515707 · 2488753), que baixaram por aqui. **Pedir** a
 * certidão é outra coisa: exige conta GOV.BR nível prata ou ouro a cada pedido, e essa frente não
 * existe (`docs/verticais/advocacia/certidoes-govbr-eproc.md`). Por isso
 * {@see self::protocoloPronto()} devolve `false` cravado: o cliente compra o mesmo card, a revenda
 * protocola como sempre, e só a conferência — R$ 0,20 do ciclo de R$ 0,52 — passa a ser nossa.
 *
 * 🔴 **Não é a família do SAJ com outro nome.** O TJSP tem dois acervos que não se enxergam, e os
 * próprios documentos mandam somar um com o outro. Ver {@see SajDistribuicaoDiretaFonteBase}, que é
 * a irmã de desenho — não de portal.
 *
 * ## O que o PDF precisa confirmar antes de virar veredito
 *
 * A resposta da origem não diz que certidão voltou: quem diz é o documento. Cada filha declara a
 * {@see self::instanciaEsperada()} e, quando o modelo a publica, a {@see self::natureza()} — e
 * {@see self::divergencia()} recusa o veredito se qualquer uma não bater. É a trava que faltou ao
 * TJMG em 2026-08-28, quando um pedido criminal recebeu uma certidão cível e ninguém percebeu.
 *
 * ⚠️ **O documento traz a RAIZ do CNPJ** (*"Raiz do CNPJ: 63.112.970"*), nunca o número inteiro, e
 * a certidão é emitida POR NOME — o próprio rodapé avisa que o tribunal não cruza NOME × CNPJ.
 * Comparar strings acusaria divergência em toda certidão de PJ, então quem responde "é do meu
 * alvo?" é o `documento_confere` que o provider calcula pela raiz.
 *
 * 🔴 **Preço é do PRODUTO.** `custoCreditos()` lê a MESMA env da vendida — zero aqui daria a
 * certidão de graça a todo plano, o de entrada inclusive.
 */
abstract class EprocCertidaoDiretaFonteBase implements FonteCertidaoDireta, FonteDocumentoVigente, FonteEtapa2Processando
{
    /** Sigla do tribunal no portal e no slug. Só `tjsp` está exercido. */
    protected function tribunal(): string
    {
        return 'tjsp';
    }

    /**
     * A instância que o cabeçalho do PDF tem de declarar, na grafia do documento.
     *
     * É o que separa o 1º do 2º grau — os dois produtos cíveis são o MESMO endpoint com outro
     * parâmetro, e o PDF é a única prova de qual deles voltou.
     */
    abstract protected function instanciaEsperada(): string;

    /**
     * Expressão que a frase *"registros de distribuições de … no sistema eproc"* precisa casar.
     *
     * `null` onde o modelo não nomeia a natureza — é o caso do 2º grau, que descreve as Seções em
     * vez de nomear. Ali a conferência de instância carrega sozinha, e inventar uma frase faria
     * toda certidão de 2ª instância voltar INDETERMINADA.
     */
    protected function natureza(): ?string
    {
        return null;
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'eproc_certidoes';
    }

    public function slug(): string
    {
        return 'eproc-certidoes/'.$this->tribunal().'/pedido';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function slugObter(array $alvo): string
    {
        return 'eproc-certidoes/'.$this->tribunal().'/obter';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.'.$this->chave(), 2.00);
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /** Conferência por aqui: portal conhecido e chave liberada. */
    public function pronta(): bool
    {
        return (string) config('consultas.providers.eproc_certidoes.portais.'.$this->tribunal(), '') !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    /**
     * Modelo do formulário (`modelo[]`): `1` Cível, `2` Criminal, `3` Eleitoral. Cível por padrão
     * — só a criminal sobrescreve. Ver campo real em §"Reconhecimento do protocolo" do doc.
     */
    protected function modeloFormulario(): string
    {
        return '1';
    }

    /**
     * `instancia` do formulário deriva de {@see self::instanciaEsperada()} — sem duplicar estado.
     *
     * 🔴 Medido no envio real de 2026-09-22: é RADIO (`name="instancia"`, `value="1"`/`"2"`) e é
     * OBRIGATÓRIO em qualquer grau — "Favor escolher a instância Judicial" voltou mesmo pro 1º
     * grau, quando a suposição original era que só o 2º grau precisava declarar o valor.
     */
    protected function instanciaFormulario(): string
    {
        return str_contains($this->instanciaEsperada(), 'Segundo') ? '2' : '1';
    }

    /**
     * Trava explícita, igual `RPA_ONR_PERMITIR_PROTOCOLO`/`RPA_TJMG_PERMITIR_PROTOCOLO`: ato
     * jurídico em nome do consultado nunca liga sozinho. Config nasce ausente == `false`.
     *
     * Também exige `pronta()`: sem o portal configurado e a chave liberada na vitrine, protocolar
     * não faz sentido — `CaminhoDiretoResolver::efetiva()` só troca a instância quando os dois
     * gates fecham juntos.
     */
    public function protocoloPronto(): bool
    {
        return $this->pronta() && (bool) config('consultas.providers.eproc_certidoes.protocolo_direto', false);
    }

    /**
     * Nome e documento são o mínimo que qualquer pedido exige; o resto o formulário aceita como
     * "declaro não conhecer" (ver {@see self::params()}). Sem e-mail do solicitante configurado,
     * nem tenta — é o mesmo gate que a etapa 2 já usa.
     *
     * ⚠️ A conferência não passa por aqui: `CaminhoDiretoResolver::conferenteDaEtapa2()` troca o
     * conferente olhando só `pronta()`, porque ler um pedido que já existe não depende do alvo.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return filled(config('advocacia.email_solicitante'))
            && $this->documentoDe($alvo) !== ''
            && $this->nomeDe($alvo) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if (! $this->protocoloPronto()) {
            return 'O pedido direto ao eproc do TJSP ainda não foi liberado — esta certidão é solicitada pelo caminho pago.';
        }

        return 'Falta nome ou documento do consultado para protocolar diretamente no eproc.';
    }

    /**
     * Campos do `POST /processaCertidao`, contrato medido em 2026-09-22 (reconhecimento, nenhum
     * envio real) — `docs/verticais/advocacia/certidoes-govbr-eproc.md` §3.4/§4.
     *
     * 🔴 **PF nunca inventa dado que o alvo não tem.** RG, filiação, nascimento, estado civil e
     * nacionalidade são OPCIONAIS no formulário (tela com "Declaro não conhecer" por campo) — a
     * mesma lição do SAJ (`SajDistribuicaoDiretaFonteBase`): exigi-los faria a fonte sumir para
     * quase todo CPF. Por padrão TODOS entram como "não tem"; quando o alvo trouxer o dado no
     * futuro, é aqui que ele passa a viajar.
     */
    public function params(array $alvo): array
    {
        $documento = $this->documentoDe($alvo);
        $ehPf = Documento::ehCpf($documento);

        $params = [
            // 🔴 Medido no envio real de 2026-09-22: `<select id="tipo_pessoa">` vem `disabled` no
            // HTML — navegador nenhum submete campo `disabled`, e é `tipo_pessoa_hidden` que o
            // servidor de fato valida ("Favor escolher o tipo de pessoa" voltou com `tipo_pessoa`
            // preenchido e `tipo_pessoa_hidden` no valor padrão do formulário). Mandamos os DOIS:
            // `tipo_pessoa` é o que a tela usa pra repopular o "valor anterior" se algo mais falhar.
            'tipo_pessoa' => $ehPf ? '1' : '2',
            'tipo_pessoa_hidden' => $ehPf ? '1' : '2',
            // 🔴 Medido no mesmo envio: o campo `cnpj` do formulário pede a RAIZ (8 dígitos) —
            // "O cnpj informado não contém uma raiz de CNPJ válida." com o número inteiro. Bate
            // com o que o PDF de SAÍDA já ensinava (a certidão só imprime a raiz).
            ($ehPf ? 'cpf' : 'cnpj') => $ehPf ? $documento : substr($documento, 0, 8),
            'nome' => $this->nomeDe($alvo),
            // 🔴 Achado no envio real #6 (2026-09-23), depois de 5 envios respondendo 500: o
            // campo do formulário É `modelo[]` (checkbox HTML, `<input name="modelo[]" ...>`), e a
            // chave `modelo` (sem colchetes) NUNCA existiu no form — o array antigo virava
            // `modelo=1` no urlencode do RPA, então o backend nunca recebia o campo que o form
            // exige. Forte candidato pra causa do 500 que os envios #5/#6 mostraram vindo do
            // PRÓPRIO `certidoes.tjsp.jus.br` (confirmado com o nome exato lido do HTML real).
            'modelo[]' => $this->modeloFormulario(),
            // RADIO obrigatório em qualquer grau — ver docblock de `instanciaFormulario()`.
            'instancia' => $this->instanciaFormulario(),
            'finalidade' => (string) config('advocacia.eproc_certidoes.finalidade_padrao', 'Diligência'),
            'email' => (string) config('advocacia.email_solicitante'),
            'endereco_nao_tem' => '1',
            // 🔴 Medido no mesmo envio: `pais_endereco` NÃO é dispensado por `endereco_nao_tem=1`
            // — "Favor escolher o país" voltou mesmo com ele marcado. `1` = BRASIL no select real;
            // seguro por padrão porque hoje só protocolamos alvo nosso, sempre brasileiro.
            'pais_endereco' => '1',
            // 🔴 Medido no envio seguinte: `estado_endereco`/`municipio_endereco` TAMBÉM não são
            // dispensados por `endereco_nao_tem=1`. `municipio_endereco` é populado por AJAX
            // (`GET /municipios/{estado}`) — SP = `35`, capital SÃO PAULO = `5347`, endereço da
            // PRÓPRIA empresa (hoje só protocolamos alvo nosso; alvo de terceiro exigiria ler o
            // endereço real dele, não este padrão).
            'estado_endereco' => '35',
            'municipio_endereco' => '5347',
            'declaracaoLGPD' => '1',
            'declaracaoVeracidadeDados' => '1',
            // 🔴 Lidos no HTML real do formulário (envio #6, 2026-09-23): existem, não têm valor
            // default, e nenhum erro de validação visto até aqui os exigiu — mas um navegador real
            // SEMPRE manda os 3 (vazios). Mandamos também, por fidelidade ao POST real, em vez de
            // simplesmente omitir a chave (que é o que um `fetch` cru faz por padrão).
            'certidao_terceiros' => '',
            'oldIdMunicipio' => '',
            'firstLoad' => '',
        ];

        if ($ehPf) {
            $params += [
                'rg_nao_tem' => '1',
                'nacionalidade_nao_tem' => '1',
                'estado_civil_nao_tem' => '1',
                'nome_mae_nao_tem' => '1',
                'nome_pai_nao_tem' => '1',
                'data_nascimento_nao_tem' => '1',
            ];
        }

        return $params;
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'nao_aplicavel') {
            return [
                $this->chave() => [
                    'status' => 'INDISPONIVEL',
                    'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
                ],
                'consultas_realizadas' => [$this->chave()],
            ];
        }

        return [];
    }

    /**
     * A correlação do pedido, quando ele nasce por aqui — hoje nunca, porque não protocolamos.
     *
     * Fica declarada porque o contrato de 2 etapas a exige e porque o dia em que o GOV.BR abrir,
     * é este o campo que a tela de resultado devolve.
     */
    public function extrairCorrelacao(array $data): array
    {
        $numero = $this->texto($data['numero_pedido'] ?? null);

        return $numero === '' ? [] : ['numero_pedido' => $numero];
    }

    /**
     * 🔴 O pedido veio da REVENDA, e é a correlação DELA que chega aqui.
     *
     * A vendida grava `{"numero_pedido": "2515707"}` (conferido nos pedidos #23, #27 e #29), e o
     * portal público pede exatamente isso mais o documento do titular. É o que torna a troca de
     * conferente possível sem tocar em nada do que já foi vendido.
     */
    public function paramsObter(array $alvo, array $correlacao): array
    {
        $documento = $this->documentoDe($alvo);

        return [
            'numero_pedido' => (string) ($correlacao['numero_pedido'] ?? ''),
            Documento::ehCpf($documento) ? 'cpf' : 'cnpj' => $documento,
        ];
    }

    /**
     * 🔴 Só "NADA CONSTAR"/"NÃO CONSTA" lido no PDF, na instância pedida, vira Negativa; a fórmula
     * explícita de ocorrência vira Positiva; tudo o mais é INDETERMINADO, com o documento anexo.
     *
     * Nunca se afirma nada por AUSÊNCIA de frase — `null` é o que um PDF ilegível produz, e lê-lo
     * como "consta" acusaria o alvo ([[feedback-flag-nada-consta-mente]]).
     */
    public function mapearObter(array $data): array
    {
        $nadaConsta = $data['nada_consta'] ?? null;
        $temPdf = $this->texto($data['comprovante_bytes_base64'] ?? null) !== '';

        if (! $temPdf && ! is_bool($nadaConsta)) {
            return ['pronta' => false, 'bloco' => []];
        }

        $divergencia = $this->divergencia($data);

        if ($divergencia !== null) {
            Log::error('eproc: certidão entregue não confere com o pedido', [
                'fonte' => $this->chave(),
                'certidao' => $this->texto($data['certidao_codigo'] ?? null),
                'motivo' => $divergencia,
            ]);
        }

        $negativa = $divergencia === null && $nadaConsta === true;
        $positiva = $divergencia === null && $nadaConsta === false;

        return [
            'pronta' => true,
            'bloco' => [
                'status' => match (true) {
                    $negativa => 'Negativa',
                    $positiva => 'Positiva',
                    default => 'INDETERMINADO',
                },
                'nada_consta' => $negativa ? true : ($positiva ? false : null),
                'certidao_codigo' => $this->texto($data['certidao_codigo'] ?? null) ?: null,
                'emissao_data' => $data['emissao_data'] ?? null,
                // 🔴 O eproc NÃO declara vigência. Os 90 dias impressos são o prazo em que a
                // autenticidade pode ser conferida no portal — gravar aquilo como validade encheria
                // o acervo de vencimento inventado.
                'data_validade' => null,
                'comprovante' => null,
                'comprovante_bytes_base64' => $data['comprovante_bytes_base64'] ?? null,
                'mensagem' => $divergencia ?? $this->mensagem($negativa, $positiva, $data),
            ],
        ];
    }

    /**
     * O portal não distingue "ainda não emitida" de "não existe" — os dois devolvem a mesma página.
     * Vale a leitura que não joga fora um pedido pago: reconferir, o que aqui é gratuito. Quem
     * encerra é `maxVerificacoes()`.
     */
    public function etapa2AindaProcessando(array $raw): bool
    {
        return array_filter((array) ($raw['errors'] ?? [])) !== [];
    }

    public function prazoInicialMinutos(): int
    {
        return (int) config('advocacia.eproc_certidoes.prazo_inicial_min', 15);
    }

    public function intervaloVerificacaoMinutos(int $tentativa): int
    {
        $escala = (array) config('advocacia.eproc_certidoes.intervalos_min', [30, 120, 360, 720, 1440]);
        $idx = max(0, min($tentativa - 1, count($escala) - 1));

        return (int) ($escala[$idx] ?? 1440);
    }

    public function maxVerificacoes(): int
    {
        return (int) config('advocacia.eproc_certidoes.max_verificacoes', 10);
    }

    public function documentoComVigencia(): bool
    {
        return true;
    }

    public function blocoCertidao(array $bloco): array
    {
        return $bloco;
    }

    /** O que desautoriza ler este PDF como veredito deste produto, ou `null` quando confere. */
    private function divergencia(array $data): ?string
    {
        $instancia = $this->texto($data['instancia'] ?? null);

        if ($instancia !== '' && ! str_contains($instancia, $this->instanciaEsperada())) {
            return 'O TJSP devolveu uma certidão de outra instância ('.$instancia.'). '
                .'Ela não vale como a certidão pedida, e por isso não é apresentada como resultado.';
        }

        $natureza = $this->natureza();
        $registros = $this->texto($data['registros'] ?? null);

        // Natureza ilegível NÃO acusa divergência: seria trocar um erro por outro.
        if ($natureza !== null && $registros !== '' && preg_match($natureza, $registros) !== 1) {
            return 'O TJSP devolveu uma certidão de outra natureza ('.$registros.'). '
                .'Ela não vale como a certidão pedida, e por isso não é apresentada como resultado.';
        }

        // 🔴 Comparação por RAIZ, feita pelo provider: o PDF só imprime a raiz do CNPJ, e exigir o
        // número inteiro acusaria toda certidão de PJ.
        if (($data['documento_confere'] ?? null) === false) {
            return 'O TJSP devolveu uma certidão em nome de outro documento. Ela não é apresentada como resultado.';
        }

        return null;
    }

    private function mensagem(bool $negativa, bool $positiva, array $data): string
    {
        if ($negativa) {
            $registros = $this->texto($data['registros'] ?? null);

            return trim('Pesquisou: '.($registros !== '' ? $registros : $this->instanciaEsperada()).'.')
                .' Documento emitido pelo TJSP no sistema eproc.';
        }

        if ($positiva) {
            return 'O TJSP encontrou registros em nome do consultado — leia o documento anexo, que os lista.';
        }

        return 'O TJSP emitiu a certidão, mas o texto não traz a fórmula de "nada consta". '
            .'O resultado é indeterminado — leia o documento anexo.';
    }

    private function documentoDe(array $alvo): string
    {
        return Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));
    }

    private function nomeDe(array $alvo): string
    {
        return $this->texto($alvo['razao_social'] ?? $alvo['nome'] ?? null);
    }

    private function texto(mixed $valor): string
    {
        return is_scalar($valor) ? trim((string) $valor) : '';
    }
}
