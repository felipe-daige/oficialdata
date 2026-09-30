<?php

namespace App\Jobs;

use App\Models\ConsultaResultado;
use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\FonteRegistry;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use App\Support\HoraBr;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Põe a IMAGEM da tela da origem dentro do nosso comprovante.
 *
 * Vale para origem que não emite documento nenhum (CETESB, SIAM/MG): a página é toda a evidência
 * que existe, e um PDF que só transcreve o resultado pede fé em quem transcreveu. Com a imagem, o
 * leitor vê a tela do órgão; com o SHA-256 impresso ao lado, dá para conferir que ela saiu dos
 * bytes daquela consulta.
 *
 * 🔴 **Não navega no portal — renderiza o HTML já arquivado.** Repetir a navegação bateria de novo
 * num servidor público e poderia trazer uma tela DIFERENTE da que virou resultado, com o hash do
 * papel apontando para outra coisa. O container recebe caminho de arquivo, nunca URL para visitar.
 *
 * 🔴 **Fora do caminho crítico**, como a impressão do comprovante do ONR: subir chromium leva
 * segundos e prenderia o worker com o cliente parado na tela de processamento. Quando este job
 * roda, o cliente já tem resultado e já tem comprovante — a imagem só melhora a peça, e falhar
 * aqui não tira nada de quem pagou.
 *
 * 🔴 **Nunca substitui comprovante que não seja o sintético.** Se a fonte um dia passar a entregar
 * documento próprio, ele vence a nossa imagem.
 */
class CapturarTelaOrigemJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 240;

    /** Respiro entre tentativas: chromium ocupado é janela, não sorteio por requisição. */
    public array $backoff = [20];

    public function __construct(
        public int $loteId,
        public string $alvoTipo,
        public int $alvoId,
        public string $chaveFonte,
        public int $userId,
        public string $rotulo,
        public string $documento = '',
        public string $alvoNome = '',
    ) {}

    public function handle(RpaClient $rpa, ComprovanteArquivador $arquivador, FonteRegistry $registry): void
    {
        if (! config('consultas.comprovantes.paginas_origem.captura.ativa', true) || ! $rpa->configurado()) {
            return;
        }

        $chaveEscopo = $this->alvoTipo === 'cliente' ? 'cliente_id' : 'participante_id';

        $resultado = ConsultaResultado::where('consulta_lote_id', $this->loteId)
            ->where($chaveEscopo, $this->alvoId)
            ->first();

        if ($resultado === null) {
            // Despachado de dentro do `consultarFonte`, que roda ANTES da persistência fechar.
            $this->release(15);

            return;
        }

        $bloco = (array) (((array) $resultado->resultado_dados)[$this->chaveFonte] ?? []);

        // Comprovante que já não é o nosso sintético (fonte passou a entregar documento, ou outra
        // corrida ganhou): não há o que melhorar, e sobrescrever seria perda.
        if ($bloco === [] || ($bloco['comprovante_sintetico'] ?? false) !== true) {
            return;
        }

        $documento = $this->documento !== '' ? $this->documento : (string) ($bloco['documento'] ?? '');
        $paginas = $this->paginasParaCapturar($bloco, $documento);
        if ($paginas === []) {
            return;
        }

        // Fora de `comprovantes/`: ali dentro cada diretório é de um usuário, e a central lista
        // por esse desenho. PNG de insumo não é arquivo do cliente — vive e morre neste job.
        $pasta = 'rpa-captura/'.Str::ulid();
        $destino = 'app/private/'.$pasta;
        $resposta = $rpa->capturarTelas($paginas, $destino);

        $capturas = $this->comImagens((array) ($resposta['capturas'] ?? []));

        if ($capturas === []) {
            Log::info('captura de tela da origem não produziu imagem', [
                'fonte' => $this->chaveFonte,
                'lote' => $this->loteId,
                'codigo' => $resposta['codigo'] ?? null,
            ]);

            return;
        }

        $arquivo = $arquivador->arquivarEvidenciaNadaConsta(
            $this->userId,
            $this->chaveFonte,
            $this->rotulo,
            [
                'documento' => $documento,
                'alvo_nome' => $this->alvoNome,
                'mensagem' => (string) ($bloco['mensagem'] ?? ''),
                'registros' => (array) ($bloco['registros'] ?? []),
                'colunas' => $this->colunasDaFonte($registry),
                // 🔴 Sem as fichas, fonte-ficha (sem `registros`) saía "Nada consta" nesta segunda
                // versão do PDF — lote 814, SPU com 5 imóveis. E sem a hora da consulta, o
                // documento datava pela hora desta emissão.
                'fichas' => $this->fichasDaFonte($registry, $bloco),
                'consultado_em' => $bloco['consultado_em'] ?? null,
                'procedencia' => (array) ($bloco['origem_paginas'] ?? []),
                'capturas' => $capturas,
            ],
        );

        // As PNG do container são insumo, não acervo: já viraram bytes dentro do PDF. Deixá-las no
        // volume dobraria o armazenamento de cada consulta sem ninguém apontar para elas.
        Storage::disk('local')->deleteDirectory($pasta);

        if ($arquivo === null) {
            return;
        }

        // Releitura ANTES de gravar: outras fontes do mesmo lote podem ter escrito no
        // `resultado_dados` no intervalo, e gravar a cópia velha apagaria o trabalho delas.
        $resultado->refresh();
        $dados = (array) $resultado->resultado_dados;
        $anterior = (array) ($dados[$this->chaveFonte] ?? []);

        if (($anterior['comprovante_sintetico'] ?? false) !== true) {
            return;
        }

        $dados[$this->chaveFonte]['comprovante_arquivo'] = $arquivo['path'];
        $dados[$this->chaveFonte]['comprovante_arquivado_em'] = $arquivo['arquivado_em'];
        $dados[$this->chaveFonte]['comprovante_com_tela'] = true;

        // O sintético sem imagem continua no disco (documento de consulta não se apaga) e passa a
        // constar como versão anterior — senão vira arquivo sem origem na central do cliente.
        $dados[$this->chaveFonte] = ComprovanteArquivador::preservarComprovanteAnterior(
            $anterior,
            $dados[$this->chaveFonte],
        );

        $resultado->resultado_dados = $dados;
        $resultado->save();

        Log::info('comprovante com imagem da tela da origem anexado', [
            'resultado_id' => $resultado->id,
            'fonte' => $this->chaveFonte,
            'path' => $arquivo['path'],
            'telas' => count($capturas),
        ]);
    }

    /**
     * Páginas arquivadas, no formato que o container entende: caminho relativo a `storage/` e a URL
     * de onde a página veio (vira `<base href>` lá, para o CSS e as imagens do portal resolverem).
     *
     * Vai junto o CARIMBO — endereço, hora, alvo e SHA-256 — que o container prega no topo da
     * imagem, e os termos a destacar. Sem isso a procedência existiria só na tabela do PDF, e a
     * imagem recortada dali (que é como print circula) não provaria nada.
     *
     * @param  array<string, mixed>  $bloco
     * @return list<array{titulo:string,arquivo:string,base_url:string,carimbo:array<string,string>,destacar:list<string>}>
     */
    private function paginasParaCapturar(array $bloco, string $documento): array
    {
        $teto = max(1, (int) config('consultas.comprovantes.paginas_origem.captura.max_paginas', 3));
        $paginas = [];

        foreach ((array) ($bloco['origem_paginas'] ?? []) as $pagina) {
            if (! is_array($pagina) || empty($pagina['arquivo']) || count($paginas) >= $teto) {
                continue;
            }

            // Página que não é tela (JSON de API) não se fotografa. O `ProcessarConsultaJob` já não
            // despacha este job nesse caso; a trava fica aqui também porque o job é reenfileirável
            // e um lote misto — origem raspada + origem de API na mesma fonte — chegaria até aqui.
            if (($pagina['formato'] ?? 'html') !== 'html') {
                continue;
            }

            // `local` tem raiz em storage/app/private; o container monta storage/ inteiro em /dados.
            $paginas[] = [
                'titulo' => (string) ($pagina['titulo'] ?? ''),
                'arquivo' => 'app/private/'.ltrim((string) $pagina['arquivo'], '/'),
                'base_url' => (string) ($pagina['url'] ?? ''),
                'carimbo' => [
                    'url' => (string) ($pagina['url'] ?? ''),
                    'recebido_em' => $this->momentoDaPagina($pagina),
                    'sha256' => (string) ($pagina['sha256'] ?? ''),
                    'documento' => Documento::formatar($documento) ?? $documento,
                    'alvo' => $this->alvoNome,
                ],
                'destacar' => $this->termosParaDestacar($documento, $this->alvoNome),
            ];
        }

        return $paginas;
    }

    /**
     * Hora em que a ORIGEM devolveu os bytes, no fuso de quem lê. `arquivado_em` é gravado no mesmo
     * instante do download, então é essa a hora — não a da captura, que acontece minutos depois e
     * daria a entender que o portal foi visitado de novo.
     *
     * @param  array<string, mixed>  $pagina
     */
    private function momentoDaPagina(array $pagina): string
    {
        $bruto = (string) ($pagina['arquivado_em'] ?? '');

        if ($bruto === '') {
            return '';
        }

        return HoraBr::de($bruto) ?? '';
    }

    /**
     * O que pintar na tela para o leitor achar o alvo sem varrer a página.
     *
     * O documento entra nas DUAS grafias, porque portal ora imprime com pontuação, ora só dígitos.
     * O nome entra junto porque em várias telas o documento não aparece no corpo — o SIAM, por
     * exemplo, devolve a relação de processos com a razão social no cabeçalho e o CNPJ em lugar
     * nenhum. Sem o nome, a tela do RESULTADO sairia sem nenhum destaque.
     *
     * Termo curto fica de fora no container (mínimo de 4 caracteres): destacar "12" ou "S.A"
     * pintaria a tela inteira e o destaque deixaria de destacar.
     *
     * @return list<string>
     */
    private function termosParaDestacar(string $documento, string $nome): array
    {
        $termos = [];
        $digitos = preg_replace('/\D+/', '', $documento) ?? '';

        if ($digitos !== '') {
            $termos[] = $digitos;
            $formatado = Documento::formatar($digitos);

            if ($formatado !== null && $formatado !== $digitos) {
                $termos[] = $formatado;
            }
        }

        $nome = trim($nome);

        if ($nome !== '') {
            $termos[] = $nome;
        }

        return array_values(array_unique($termos));
    }

    /**
     * Troca os caminhos de PNG por data URI, que é o que o dompdf embute. O teto total existe
     * porque comprovante de 30 MB não abre no celular de quem recebe.
     *
     * @param  list<array<string, mixed>>  $capturas
     * @return list<array{titulo:string,imagens:list<string>,cortado:bool}>
     */
    private function comImagens(array $capturas): array
    {
        $tetoBytes = max(1, (int) config('consultas.comprovantes.paginas_origem.captura.max_bytes_total', 8_000_000));
        $usados = 0;
        $saida = [];

        foreach ($capturas as $captura) {
            if (! is_array($captura)) {
                continue;
            }

            $imagens = [];
            foreach ((array) ($captura['arquivos'] ?? []) as $relativo) {
                // O container devolve caminho relativo a /dados = storage/; o disco `local` começa
                // em storage/app/private, então o prefixo sai aqui.
                $path = ltrim(Str::after((string) $relativo, 'app/private/'), '/');
                if (! Storage::disk('local')->exists($path)) {
                    continue;
                }

                $bytes = (string) Storage::disk('local')->get($path);
                if ($bytes === '' || $usados + strlen($bytes) > $tetoBytes) {
                    continue;
                }

                $usados += strlen($bytes);
                $imagens[] = 'data:image/png;base64,'.base64_encode($bytes);
            }

            if ($imagens !== []) {
                $saida[] = [
                    'titulo' => (string) ($captura['titulo'] ?? ''),
                    'imagens' => $imagens,
                    'cortado' => (bool) ($captura['cortado'] ?? false),
                ];
            }
        }

        return $saida;
    }

    /**
     * Colunas do comprovante — moram na Fonte, que é quem decide o shape de `registros[]`. Sem
     * elas a tabela sairia vazia num PDF que ANTES a tinha: regenerar precisa reproduzir o papel
     * inteiro, não só a parte nova.
     *
     * @return array<string, string>
     */
    private function colunasDaFonte(FonteRegistry $registry): array
    {
        $fonte = $registry->get($this->chaveFonte);

        return $fonte instanceof FonteSemComprovanteDaOrigem ? $fonte->colunasComprovante() : [];
    }

    /**
     * A mesma forma de corpo que o `ProcessarConsultaJob` deu ao 1º PDF — ver `FonteComprovanteFicha`.
     *
     * @param  array<string, mixed>  $bloco
     */
    private function fichasDaFonte(FonteRegistry $registry, array $bloco): array
    {
        $fonte = $registry->get($this->chaveFonte);

        return $fonte instanceof \App\Services\Consultas\Contracts\FonteComprovanteFicha
            ? $fonte->fichasComprovante($bloco)
            : [];
    }
}
