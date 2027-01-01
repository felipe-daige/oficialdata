<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Cartorio\ExpedienteCartorio;
use App\Services\Consultas\Contracts\FonteAvisaProximaConferencia;
use App\Services\Consultas\Contracts\FonteCertidaoDireta;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Contracts\FonteEtapa2Processando;
use App\Services\Rpa\SessaoEprocGovbr;
use App\Support\CertidaoBadge;
use App\Support\Consultas\MunicipiosEprocTjsp;
use App\Support\DataBr;
use App\Support\Documento;
use App\Support\EmailPedidoCertidao;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

/**
 * Certidões do **eproc** pedidas e conferidas POR NÓS — caminho de execução das três que a revenda
 * vendia (`certidao_tjsp`, `certidao_tjsp_civel_2grau`, `certidao_tjsp_criminal_eproc`).
 *
 * **Conferir** (etapa 2) é HTTP puro: quem tem o número do pedido e o documento do titular baixa o
 * PDF em `certidoes.tjsp.jus.br/certidao/download`, sem login — medido em 2026-09-18 nos três
 * pedidos que a revenda protocolou (2502822 · 2515707 · 2488753). Por isso só `pronta()` basta.
 *
 * **Pedir** (etapa 1) exige a conta GOV.BR prata/ouro do dono, mantida pela sessão persistida.
 * {@see self::protocoloPronto()} só abre com a trava `protocolo_direto` E a sessão viva; o contrato
 * foi medido no envio real #7 (2026-09-29, pedido 2678909, emitido minutos depois) —
 * `docs/verticais/advocacia/certidoes-govbr-eproc.md` §4.2.3. Sessão caída, a revenda protocola.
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
abstract class EprocCertidaoDiretaFonteBase implements FonteAvisaProximaConferencia, FonteCertidaoDireta, FonteDocumentoVigente, FonteEtapa2Processando
{
    /** Sigla do tribunal no portal e no slug: `tjsp` e, desde 23/11/2026, `tjms` (mesmo sistema). */
    protected function tribunal(): string
    {
        return 'tjsp';
    }

    /** Sigla do tribunal no texto ao usuário ("O TJMS devolveu..."). */
    protected function sigla(): string
    {
        return strtoupper($this->tribunal());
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
     *
     * 🔴 E exige a sessão gov.br VIVA ({@see SessaoEprocGovbr}, gravada pela manutenção de 20 em
     * 20 min). Pedir é a única etapa que precisa de login; com a sessão caída, a direta devolveria
     * `SESSAO_EXPIRADA` a todo cliente. Assim, sessão caída = a revenda protocola, sem deploy.
     */
    public function protocoloPronto(): bool
    {
        return $this->pronta()
            && (bool) config('consultas.providers.eproc_certidoes.protocolo_direto', false)
            && SessaoEprocGovbr::viva($this->tribunal());
    }

    /**
     * Nome e documento são o mínimo que qualquer pedido exige. PJ declara o endereço da sede; PF pede
     * "somente com CPF" (ver {@see self::params()}), e na criminal leva ainda mãe e nascimento. Sem
     * e-mail do solicitante configurado, nem tenta: é o mesmo gate que a etapa 2 já usa.
     *
     * ⚠️ A conferência não passa por aqui: `CaminhoDiretoResolver::conferenteDaEtapa2()` troca o
     * conferente olhando só `pronta()`, porque ler um pedido que já existe não depende do alvo.
     */
    public function aplicavelPara(array $alvo): bool
    {
        if (! filled(config('advocacia.email_solicitante')) || $this->documentoDe($alvo) === '' || $this->nomeDe($alvo) === '') {
            return false;
        }

        if (Documento::ehCpf($this->documentoDe($alvo))) {
            return ! $this->exigeMaeENascimentoPf() || $this->maeENascimentoPf($alvo) !== [];
        }

        return $this->enderecoDe($alvo) !== null;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if (! $this->protocoloPronto()) {
            return 'O pedido direto ao eproc do '.$this->sigla().' ainda não foi liberado, esta certidão é solicitada pelo caminho pago.';
        }

        if (Documento::ehCpf($this->documentoDe($alvo))) {
            return $this->exigeMaeENascimentoPf() && $this->nomeDe($alvo) !== ''
                ? 'Para esta certidão por CPF, o '.$this->sigla().' exige o nome da mãe e a data de nascimento do consultado.'
                : 'Falta o nome ou o CPF do consultado para protocolar diretamente no eproc.';
        }

        return 'Falta nome, documento, UF ou município do consultado para protocolar diretamente no eproc.';
    }

    /**
     * Campos do `POST /processaCertidao`, contrato medido em 2026-09-22 (reconhecimento, nenhum
     * envio real) — `docs/verticais/advocacia/certidoes-govbr-eproc.md` §3.4/§4.
     *
     * 🔴 **PF pede "Requisitar somente com CPF" e não declara nada sobre a pessoa.** As caixas
     * `nome_mae_nao_tem`/`nome_pai_nao_tem` NÃO são "não conheço": são "Declaro não possuir esse
     * genitor no registro civil", e o PDF imprime a frase (TJMS, pedidos 13756-13758, 23/11/2026; o
     * formulário do TJSP é o mesmo, lido em 24/11/2026). Até 24/11 este método marcava todas elas em
     * PF, declarando ao tribunal que o consultado não tinha pai nem mãe. No modo somente CPF o PDF
     * sai só com nome e CPF (pedidos 13763, 13765 e 13767), sem filiação, RG nem endereço.
     */
    public function params(array $alvo): array
    {
        $documento = $this->documentoDe($alvo);
        $ehPf = Documento::ehCpf($documento);
        // `aplicavelPara()` já barrou o alvo sem endereço; o `?? ''` só evita o erro de tipo.
        $endereco = $this->enderecoDe($alvo) ?? ['estado' => '', 'municipio' => ''];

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
            // Um endereço por pedido (catch-all), como no SAJ: o TJSP manda "Pedido Aceito" e
            // "Certidão gerada" para ele, e o ingestor reconhece a cópia pelo pedido em vez de
            // jogá-la na quarentena. O provider devolve o endereço e ele fica na correlação.
            'email' => EmailPedidoCertidao::gerar(),
            'endereco_nao_tem' => '1',
            // 🔴 Medido no mesmo envio: `pais_endereco` NÃO é dispensado por `endereco_nao_tem=1`
            // — "Favor escolher o país" voltou mesmo com ele marcado. `1` = BRASIL no select real;
            // alvo sem UF/município brasileiro nem chega aqui (`aplicavelPara()`).
            'pais_endereco' => '1',
            // 🔴 Medido no envio seguinte: `estado_endereco`/`municipio_endereco` TAMBÉM não são
            // dispensados por `endereco_nao_tem=1`. E o pedido sai sob `declaracaoVeracidadeDados`:
            // o endereço é o do ALVO, lido de UF + município — ver `MunicipiosEprocTjsp`.
            'estado_endereco' => $endereco['estado'],
            'municipio_endereco' => $endereco['municipio'],
            'declaracaoLGPD' => '1',
            'declaracaoVeracidadeDados' => '1',
            // 🔴 Lido no JS do formulário real em 2026-09-29 (GET autenticado, nenhum ato): sem o
            // botão "Solicitar Certidão para outra pessoa", `nome`/`cpf` vêm TRAVADOS no titular
            // do gov.br e `tipo_pessoa` não sai de PF. O botão grava `.val(true)` — a STRING
            // "true". Os envios #1–#6 mandavam `''` junto de PJ, combinação que navegador nenhum
            // produz: candidato mais forte para o 500 dos envios #5/#6. Todo alvo nosso é
            // terceiro (a conta gov.br é do dono da casa, não do consultado).
            'certidao_terceiros' => 'true',
            // Os dois hidden que o JS da página preenche antes de qualquer submit: `firstLoad` no
            // init e `oldIdMunicipio` ao escolher o município.
            'oldIdMunicipio' => $endereco['municipio'],
            'firstLoad' => '1',
            // Texto vazio viaja vazio. `outros_dados_endereco` NÃO entra: `endereco_nao_tem` o
            // desabilita, e campo desabilitado não é submetido.
            'telefone' => '',
            // O botão de submit tem nome — navegador manda o botão clicado.
            'enviar' => 'Enviar',
        ];

        if (! $ehPf) {
            return $params;
        }

        // O modo somente CPF esconde o bloco de endereço, e campo escondido pelo portal não é dado
        // que se declare: PF não manda endereço nenhum.
        return array_diff_key($params, array_flip(['endereco_nao_tem', 'pais_endereco', 'estado_endereco', 'municipio_endereco', 'oldIdMunicipio']))
            + ['requisicao_somente_com_cpf_checkbox' => '1']
            + $this->maeENascimentoPf($alvo);
    }

    /**
     * Criminal (`modelo[]` 2) e eleitoral (3) exigem nome da mãe e data de nascimento mesmo no modo
     * somente CPF. Lido no formulário do TJSP em 24/11/2026: "Para a emissão das certidões eleitoral e
     * criminal, os campos Nome da Mãe e Data de Nascimento são de preenchimento obrigatório".
     */
    protected function exigeMaeENascimentoPf(): bool
    {
        return in_array($this->modeloFormulario(), ['2', '3'], true);
    }

    /**
     * Mãe e nascimento do alvo, no formato do formulário (`dd/mm/aaaa`), quando o modelo os exige e o
     * alvo traz os dois. Vazio quando o modelo não os pede, ou quando falta um deles: nunca se
     * completa com "não conheço".
     *
     * @return array<string, string>
     */
    private function maeENascimentoPf(array $alvo): array
    {
        if (! $this->exigeMaeENascimentoPf()) {
            return [];
        }

        $mae = $this->texto($alvo['nome_mae'] ?? null);
        $nascimento = DataBr::parse($this->texto($alvo['birthdate'] ?? $alvo['data_nascimento'] ?? null))?->format('d/m/Y');

        return $mae !== '' && $nascimento !== null ? ['nome_mae' => $mae, 'data_nascimento' => $nascimento] : [];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        // Etapa 1 aceita: o pedido existe no tribunal e a certidão ainda vai ser baixada.
        if ($status === 'sucesso') {
            $numero = $this->texto($raw['data'][0]['numero_pedido'] ?? null);

            return [
                $this->chave() => [
                    'status' => CertidaoBadge::STATUS_EM_ANDAMENTO,
                    'certidao_codigo' => $numero !== '' ? $numero : null,
                    'emissao_data' => null,
                    'data_validade' => null,
                    'mensagem' => 'Certidão solicitada ao '.strtoupper($this->tribunal())
                        .' no sistema eproc, que declara emitir em até 5 dias úteis. Você será avisado'
                        .' quando ela estiver disponível.',
                ],
                'consultas_realizadas' => [$this->chave()],
            ];
        }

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
     * A correlação do pedido protocolado por aqui: o `Número do Pedido` da tela de sucesso, mais o
     * endereço de e-mail do pedido — `CertidaoEmailIngestor` casa a cópia do tribunal por ele.
     */
    public function extrairCorrelacao(array $data): array
    {
        $numero = $this->texto($data['numero_pedido'] ?? null);

        if ($numero === '') {
            return [];
        }

        $email = strtolower($this->texto($data['email_envio'] ?? null));

        return $email !== '' ? ['numero_pedido' => $numero, 'email_envio' => $email] : ['numero_pedido' => $numero];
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
        // Medido no envio real #7 (2026-09-29): o e-mail "Certidão n. 2678909 gerada" chegou 5 s
        // depois do protocolo.
        return (int) config('advocacia.eproc_certidoes.prazo_inicial_min', 1);
    }

    /**
     * 🔴 Cadência PLANA dentro do expediente do tribunal, não a escada 30 → 120 → 360 → 720 → 1440
     * que vale para conferência paga. Aqui conferir é gratuito (2 GETs públicos, sem login — ver
     * {@see \App\Services\Consultas\Providers\EprocCertidoesProvider}), e a escada só atrasava:
     * no lote 801 a 3ª conferência, às 09:46, remarcou a próxima para 15:46, e as seguintes iam a
     * +12 h e +24 h — certidão liberada às 10 h chegava ao cliente no fim da tarde ou no dia seguinte.
     *
     * Passadas as primeiras (relógio corrido), os minutos são de EXPEDIENTE
     * ({@see expedienteConferencia()}): o que sobra é análise manual do TJSP, que só anda em dia
     * útil, então nenhuma conferência dessas cai de madrugada ou no fim de semana. O valor
     * devolvido é "minutos de relógio até a próxima", que é o que o `CertidaoPedidoService` soma.
     */
    public function intervaloVerificacaoMinutos(int $tentativa): int
    {
        // As primeiras correm no relógio: a emissão AUTOMÁTICA (negativa limpa) sai em segundos a
        // qualquer hora, inclusive à noite e no fim de semana, e não pode esperar a manhã seguinte.
        $corridos = (array) config('advocacia.eproc_certidoes.intervalos_corridos_min', [10, 30]);
        if ($tentativa >= 1 && $tentativa <= count($corridos)) {
            return max(1, (int) $corridos[$tentativa - 1]);
        }

        $uteis = (int) config('advocacia.eproc_certidoes.intervalo_expediente_min', 60);

        $agora = now();
        $proxima = ExpedienteCartorio::de($this->expedienteConferencia())->somarMinutosUteis($agora, $uteis);

        return max(1, (int) ceil(($proxima->getTimestamp() - $agora->getTimestamp()) / 60));
    }

    public function maxVerificacoes(): int
    {
        // 🔴 O TJSP declara "até 5 (cinco) dias úteis, excluindo a data da solicitação" (e-mail de
        // pedido aceito, lote 801): a cível de quem tem processos vai para análise manual. 70
        // conferências de 1 h de expediente (11 h/dia) = ~6,4 dias úteis — o prazo e mais um dia.
        return (int) config('advocacia.eproc_certidoes.max_verificacoes', 70);
    }

    /**
     * Janela em que vale conferir. Mais larga que o expediente forense de propósito: o PDF fica
     * pronto quando o servidor do TJSP termina a análise, e errar para mais custa só uma chamada
     * gratuita. Feriado nacional sai pela {@see ExpedienteCartorio}.
     *
     * @return array{timezone: string, inicio: string, fim: string, dias: array<int, int>}
     */
    protected function expedienteConferencia(): array
    {
        return array_merge([
            'timezone' => 'America/Sao_Paulo',
            'inicio' => '08:00',
            'fim' => '19:00',
            'dias' => [1, 2, 3, 4, 5],
        ], (array) config('advocacia.eproc_certidoes.expediente', []));
    }

    /**
     * 🔴 O prazo é o que o TJSP escreve no e-mail de pedido aceito: "até 5 (cinco) dias úteis,
     * excluindo a data da solicitação". Conta dias de semana; feriado não entra na conta, e por isso
     * o texto diz "previsto", não "garantido".
     */
    public function mensagemAguardando(CarbonInterface $proxima, CarbonInterface $solicitado): string
    {
        $fuso = 'America/Sao_Paulo';
        $prox = $proxima->copy()->setTimezone($fuso);
        $prazo = $solicitado->copy()->setTimezone($fuso)->startOfDay();

        for ($uteis = 0; $uteis < 5;) {
            $prazo = $prazo->addDay();
            if (! $prazo->isWeekend()) {
                $uteis++;
            }
        }

        $hoje = now()->setTimezone($fuso);
        $dia = match (true) {
            $prox->isSameDay($hoje) => 'hoje',
            $prox->isSameDay($hoje->copy()->addDay()) => 'amanhã',
            default => $prox->format('d/m'),
        };

        return 'Aguardando o '.strtoupper($this->tribunal()).', prazo até '.$prazo->format('d/m').'. '
            .'Próxima conferência: '.$dia.' às '.$prox->format('H:i').'.';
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
    protected function divergencia(array $data): ?string
    {
        $instancia = $this->texto($data['instancia'] ?? null);

        if ($instancia !== '' && ! str_contains($instancia, $this->instanciaEsperada())) {
            return 'O '.$this->sigla().' devolveu uma certidão de outra instância ('.$instancia.'). '
                .'Ela não vale como a certidão pedida, e por isso não é apresentada como resultado.';
        }

        $natureza = $this->natureza();
        $registros = $this->texto($data['registros'] ?? null);

        // Natureza ilegível NÃO acusa divergência: seria trocar um erro por outro.
        if ($natureza !== null && $registros !== '' && preg_match($natureza, $registros) !== 1) {
            return 'O '.$this->sigla().' devolveu uma certidão de outra natureza ('.$registros.'). '
                .'Ela não vale como a certidão pedida, e por isso não é apresentada como resultado.';
        }

        // 🔴 Comparação por RAIZ, feita pelo provider: o PDF só imprime a raiz do CNPJ, e exigir o
        // número inteiro acusaria toda certidão de PJ.
        if (($data['documento_confere'] ?? null) === false) {
            return 'O '.$this->sigla().' devolveu uma certidão em nome de outro documento. Ela não é apresentada como resultado.';
        }

        return null;
    }

    private function mensagem(bool $negativa, bool $positiva, array $data): string
    {
        if ($negativa) {
            $registros = $this->texto($data['registros'] ?? null);

            return trim('Pesquisou: '.($registros !== '' ? $registros : $this->instanciaEsperada()).'.')
                .' Documento emitido pelo '.$this->sigla().' no sistema eproc.';
        }

        if ($positiva) {
            return 'O '.$this->sigla().' encontrou registros em nome do consultado, leia o documento anexo, que os lista.';
        }

        return 'O '.$this->sigla().' emitiu a certidão, mas o texto não traz a fórmula de "nada consta". '
            .'O resultado é indeterminado, leia o documento anexo.';
    }

    protected function documentoDe(array $alvo): string
    {
        return Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));
    }

    /** @return array{estado: string, municipio: string}|null */
    private function enderecoDe(array $alvo): ?array
    {
        return MunicipiosEprocTjsp::endereco($this->texto($alvo['uf'] ?? null), $this->texto($alvo['municipio'] ?? null));
    }

    /** O alvo PF traz o nome em `nome`, e `razao_social` vazia ali não pode esconder o nome. */
    protected function nomeDe(array $alvo): string
    {
        $razao = $this->texto($alvo['razao_social'] ?? null);

        return $razao !== '' ? $razao : $this->texto($alvo['nome'] ?? null);
    }

    protected function texto(mixed $valor): string
    {
        return is_scalar($valor) ? trim((string) $valor) : '';
    }
}
