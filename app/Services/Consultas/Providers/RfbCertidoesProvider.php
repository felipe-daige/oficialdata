<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rpa\EstadoLeitura;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * CND Federal (RFB/PGFN) direto de `servicos.receitafederal.gov.br`, pelo contêiner de RPA — no
 * lugar da revenda InfoSimples.
 *
 * Molde do {@see RpaCndtProvider} (mesma casa: `RpaClient` injetado, `RespostaProvider` na saída),
 * com três diferenças que valem registro:
 *
 *  1. **Custo ZERO.** Não há provedor no meio e a origem não cobra emissão, então `price` é sempre
 *     `0.0` e `billable` sempre `false` — inclusive no sucesso. É a única fonte assim.
 *  2. **O captcha é invisível e resolvido pelo PRÓPRIO navegador**, não por OCR: não há imagem para
 *     mandar a solucionador. O contêiner retenta até a origem aceitar, e retentar não custa nada.
 *  3. **A porta é probabilística**, então "não passou" é o caminho normal, não exceção. Nunca vira
 *     veredito e nunca cobra.
 *
 * 🔴 **SEM FALLBACK — decisão de produto (2026-09-04).** O fallback para a revenda existiu por
 * algumas horas e foi REMOVIDO a pedido do Felipe: o objetivo desta fonte é independência do
 * provedor, e uma rede paga por baixo devolve a dependência que ela veio eliminar. Se o robô não
 * entrega, o desfecho é honesto — nada de certidão, nada de cobrança.
 *
 * ⚠️ Não recolocar sem decisão explícita. Se um dia voltar, o histórico do que foi medido está em
 * `docs/plataforma/rpa/cnd-federal.md`.
 *
 * 🔴 **Três desfechos, e a diferença entre eles é dinheiro e reputação:**
 *
 *  - **PDF na mão** → `sucesso`, com o tipo que a ORIGEM declarou (`Negativa`, `Positiva com
 *    efeitos de negativa`, `Positiva`). Repassado como veio: colapsar os três em dois apaga a
 *    situação real de quem tem débito com exigibilidade suspensa.
 *  - **`SemDireitoCertidao`** → `indeterminado`. É o **`611` da InfoSimples**: a origem diz que os
 *    dados dela são insuficientes para emitir pela Internet — **não** diz que há débito. Medido em
 *    2026-09-03 num CNPJ que TINHA certidão válida publicada e ainda assim teve a emissão online
 *    recusada. Traduzir isso em "Positiva" acusaria de dívida quem está regular — é literalmente o
 *    bug do `certidao_tcu` de 2026-07-29 (regra dura do CLAUDE.md).
 *  - **Robô não entregou** (captcha, cadência, timeout, qualquer coisa) → `retry` **com bloco**,
 *    sem cobrar. `retry` porque é o status que ESTORNA; o bloco (produzido em
 *    `CndFederalDiretaFonte::normalizar`) é o que faz o card aparecer dizendo que não concluiu.
 *    Sem ele a fonte sumia da tela e o cliente esperava minutos por um resultado que não a
 *    mencionava.
 *
 * ⚠️ **CONSULTAR PODE SER EMITIR.** Quando não há certidão válida no período, o contêiner emite uma
 * nova — documento real, com código de autenticidade e 180 dias de validade. Não há dry-run.
 *
 * ⚠️ **Exige Google Chrome em amd64 no nó de RPA.** Com o chromium do Debian em arm64 o placar é
 * 0/120; com o `.deb` oficial do Google em amd64, 8/10 — a diferença é o binário, e o Google não
 * publica Chrome para Linux arm64. Contrato e medições: `docs/plataforma/rpa/cnd-federal.md`.
 */
class RfbCertidoesProvider implements ConsultaProvider
{
    /** A origem devolve isto quando se recusa a emitir por dado insuficiente. É o `611`. */
    private const SEM_DIREITO = 'SemDireitoCertidao';

    /**
     * Códigos que precisam de MÃO HUMANA — viram `fatal`, que estorna e alerta.
     *
     * `032` é contrato da API que mudou; `SELETOR_AUSENTE`/`FORMA_INESPERADA` são a tela da origem
     * que mudou. Nos três casos insistir não adianta e o silêncio esconde o conserto. Todo o resto
     * (captcha, cadência, timeout) é transitório e vira `retry`.
     */
    private const EXIGE_HUMANO = ['032', 'SELETOR_AUSENTE', 'FORMA_INESPERADA'];

    public function __construct(private RpaClient $rpa = new RpaClient) {}

    public function nome(): string
    {
        return 'rfb_certidoes';
    }

    /**
     * @param  array{ni?:string, tipo?:string, nascimento?:string, teto?:int}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = preg_replace('/\D/', '', (string) ($params['ni'] ?? ''));
        $tipo = strtoupper((string) ($params['tipo'] ?? 'PJ'));
        $nascimento = $params['nascimento'] ?? null;

        if (strlen($documento) !== 11 && strlen($documento) !== 14) {
            // Defeito nosso (o alvo chegou ao motor sem documento): `fatal`, nunca
            // `erro_participante` — essa é a única classe que não devolve o valor.
            return new RespostaProvider('fatal', 422, ['_faltando' => 'documento'],
                'A CND Federal não chegou a ser pedida: o alvo veio sem CPF/CNPJ válido.',
                billable: false, price: 0.0);
        }

        // A origem exige nascimento para PF — a tela `#/home/cpf` tem um segundo campo obrigatório,
        // e sem ele o formulário não submete NEM RECLAMA. Barrar aqui evita queimar o teto inteiro
        // de tentativas contra um erro que nenhuma retentativa conserta.
        if ($tipo === 'PF' && blank($nascimento)) {
            return new RespostaProvider('fatal', 422, ['_faltando' => 'data_nascimento'],
                'A emissão direta na Receita para CPF exige a data de nascimento do titular.',
                billable: false, price: 0.0);
        }

        // 🔴 O robô roda UMA VEZ por alvo, por janela — a segunda execução encerra na hora.
        //
        // O `ProcessarConsultaJob` retenta fonte que devolveu `retry`, e o worker ainda roda com
        // `--tries=3`: são várias oportunidades de repetir. Sem esta trava, um alvo que o robô não
        // consegue custa 540 s por volta e ~10 min por execução — foi o que prendeu o lote 555
        // (2026-09-04) e derrubou a fonte no dia em que entrou.
        //
        // Encerrar agora custa nada e mantém o desfecho honesto: sem cobrança, sem veredito sobre o
        // contribuinte, e o cliente descobre em segundos em vez de minutos.
        //
        // Chave por DOCUMENTO e TTL curto: outro cliente pedindo o mesmo CNPJ depois da janela
        // merece a tentativa gratuita.
        $jaFalhou = "cnd_federal_direta:falhou:{$documento}";

        if (Cache::get($jaFalhou)) {
            Log::info('cnd-federal-direta: robô já falhou para este alvo nesta janela, encerrando sem repetir', [
                'documento' => $documento,
            ]);

            return $this->naoConcluiu('COOLDOWN');
        }

        $r = $this->rpa->cndFederalEmitir($documento, $tipo, $nascimento, (int) ($params['teto'] ?? 40));

        if (($r['estado'] ?? '') === EstadoLeitura::SUCESSO->value && filled($r['pdf'] ?? null)) {
            return $this->sucesso($r);
        }

        $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');

        // 611: a origem não emitiu por dados insuficientes. Resposta DEFINITIVA dela sobre este
        // alvo — retentar não muda —, mas não é veredito sobre o contribuinte.
        if ($codigo === self::SEM_DIREITO) {
            return new RespostaProvider('indeterminado', 200, [
                'mensagem' => (string) ($r['mensagem'] ?? 'A Receita Federal não conseguiu emitir a certidão pela Internet.'),
            ], null, billable: false, price: 0.0);
        }

        // Defeito NOSSO ou veredito da origem: não há o que a fonte paga resolva.
        if (in_array($codigo, self::EXIGE_HUMANO, true)) {
            return $this->daFalhaDoContainer($r);
        }

        // Marca o alvo: a reexecução do job encerra na hora em vez de gastar outros 9 minutos.
        Cache::put($jaFalhou, 1, (int) config('consultas.cnd_federal_direta.cooldown_falha', 900));

        Log::info('cnd-federal-direta: robô não entregou', [
            'codigo' => $codigo,
            'tentativas' => $r['tentativas'] ?? null,
        ]);

        return $this->naoConcluiu($codigo, $r['tentativas'] ?? null);
    }

    /**
     * O robô não entregou — e não há para onde desviar, por decisão de produto.
     *
     * 🔴 **`retry`, e não `indeterminado`, e a diferença é DINHEIRO.** `ResultadoFonte::
     * ehFalhaEstornavel()` lista `fatal` e `retry`, **não** `indeterminado`: trocar o status para
     * "ficar bonito na tela" faria o cliente PAGAR por uma consulta que não entregou certidão.
     *
     * A visibilidade vem por outro caminho — `CndFederalDiretaFonte::normalizar()` produz um bloco
     * para o status `retry`, e é ele que faz o card aparecer dizendo que a emissão não concluiu.
     * Sem o bloco a fonte SUMIA do resultado, e o cliente esperava minutos por uma tela que não
     * mencionava a certidão (lote 564, 2026-09-04). Status resolve estorno; bloco resolve tela.
     */
    private function naoConcluiu(string $codigo, mixed $tentativas = null): RespostaProvider
    {
        return new RespostaProvider('retry', 0, [
            '_codigo' => $codigo,
            '_tentativas' => $tentativas,
            'mensagem' => 'A emissão direta na Receita não concluiu desta vez. Nada foi cobrado — '
                .'tente novamente em alguns minutos.',
        ], 'A Receita não liberou a emissão desta vez. O valor não foi cobrado.',
            billable: false, price: 0.0);
    }

    /**
     * PDF na mão. O `raw` é PLANO, sem o envelope `data[0]`.
     *
     * ⚠️ Difere do `RpaCndtProvider` de propósito. Lá o `data[0]` imita a InfoSimples porque a
     * `CndtFonte` é COMPARTILHADA — o mesmo `mapearSucesso` lê a revenda e o robô. Aqui a
     * `CndFederalDiretaFonte` existe só para este caminho e lê o array plano; envelopar seria
     * inventar uma casca que ninguém desembrulha.
     *
     * @param  array<string, mixed>  $r
     */
    private function sucesso(array $r): RespostaProvider
    {
        $certidao = (array) ($r['certidao'] ?? []);

        return new RespostaProvider('sucesso', 200, [
            // 🔴 O tipo vai como a ORIGEM declarou. "Positiva com efeitos de negativa" NÃO é
            // "Negativa": é débito com exigibilidade suspensa, e quem lê um parecer precisa saber a
            // diferença.
            'tipo' => $certidao['tipoCertidao'] ?? null,
            'nome' => $r['nome'] ?? null,
            'certidao_codigo' => $certidao['numeroControle'] ?? null,
            'emissao_data' => $certidao['dataEmissao'] ?? null,
            'data_validade' => $certidao['dataValidade'] ?? null,
            'situacao' => $certidao['situacao'] ?? null,
            // `segunda-via` (a certidão já existia) ou `emissao` (emitimos uma nova). Serve de
            // trilha: só o segundo cria documento novo na Receita.
            'via' => $r['via'] ?? null,
            'tentativas' => $r['tentativas'] ?? null,
            // Lido e APAGADO pelo job depois de arquivar o arquivo — nunca chega ao banco.
            'pdf' => $r['pdf'],
        ], null, billable: false, price: 0.0);
    }

    /**
     * Falha do contêiner virando resposta do provider.
     *
     * `fatal` (estorna e alerta) só no que precisa de MÃO HUMANA: layout mudou
     * (`FORMA_INESPERADA`/`SELETOR_AUSENTE` — defeito nosso, nunca `erro_participante`) ou o
     * contrato da origem quebrou (`032`, parâmetro que a API recusou). O resto é transitório.
     *
     * @param  array<string, mixed>  $r
     */
    private function daFalhaDoContainer(array $r): RespostaProvider
    {
        $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');
        $mensagem = (string) ($r['mensagem'] ?? 'A CND Federal não pôde ser emitida.');

        $fatais = ['FORMA_INESPERADA', 'SELETOR_AUSENTE', '032'];

        Log::warning('cnd-federal-direta: emissão não concluiu', [
            'codigo' => $codigo,
            'mensagem' => $r['mensagem'] ?? null,
            'via' => $r['via'] ?? null,
        ]);

        return new RespostaProvider(
            in_array($codigo, $fatais, true) ? 'fatal' : 'retry',
            (int) ($r['http'] ?? 0),
            ['_codigo' => $codigo, '_motivo' => $mensagem],
            $mensagem,
            billable: false,
            price: 0.0,
        );
    }
}
