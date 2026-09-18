<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\Contracts\Fonte;
use App\Support\Cpf;
use App\Support\Documento;

/**
 * Base das fontes servidas pelo bot `@Skynet07Robot`, via ponte MTProto.
 *
 * Espelha a `FonteDirectDataBase`, com as diferenças que vêm de a origem ser um CHAT e não uma API:
 *
 * 1. **O `slug` é o COMANDO**, com a grafia exata (`/cpf3` — que não é `/cpf`). O catálogo da
 *    grafia é `App\Support\Telegram\ComandoSkynet`.
 * 2. **Sem comprovante.** O bot responde texto de chat; não há documento com fé pública nem
 *    `site_receipt`. É fonte de DESCOBERTA — serve para achar o fio, não para provar em juízo.
 * 3. **Formato sem contrato.** É bot de terceiro: campo pode sumir sem aviso. O parser degrada em
 *    `null` em vez de explodir, porque a consulta já foi paga quando a resposta chega estranha.
 *
 * 🔴 **Gate triplo, e cada um responde por uma coisa diferente:** a ponte precisa estar ligada
 * (existe conta de usuário logada?), o comando precisa estar habilitado (este caminho de busca
 * existe no produto?) e a fonte precisa estar liberada ao público (já foi validada?). Nenhum
 * substitui o outro.
 *
 * Desenho: docs/plataforma/telegram.md
 */
abstract class FonteSkynetBase implements Fonte
{
    abstract public function chave(): string;

    /** O comando, com a grafia exata. */
    abstract public function slug(): string;

    /** Chave em `telegram.skynet.comandos` que liga este caminho de busca. */
    abstract protected function comando(): string;

    /** Recebe a ficha já estruturada pelo `RespostaSkynet`. */
    abstract protected function mapearSucesso(array $estruturado): array;

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'skynet';
    }

    public function custoCreditos(): float
    {
        return (float) config("telegram.skynet.precos.{$this->comando()}", 1.00);
    }

    public function pronta(): bool
    {
        return (bool) config('telegram.ponte.ativa', false)
            && (bool) config("telegram.skynet.comandos.{$this->comando()}", false)
            && $this->validadaParaPublico();
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    /**
     * Sem CPF válido não sai do lugar.
     *
     * 🔴 Recusar aqui é de graça; recusar depois custa uma consulta do plano do bot, porque
     * argumento malformado não devolve erro — devolve "não encontrado" DEPOIS de cobrar.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return Cpf::valido($this->documento($alvo));
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Esta fonte parte de um CPF completo e válido.';
    }

    public function params(array $alvo): array
    {
        return ['argumento' => $this->documento($alvo)];
    }

    /**
     * 🔴 **`status_consulta` é obrigatório, não enfeite** — mesma lição que a `FonteDirectDataBase`
     * aprendeu em 2026-08-27, e que aqui faltava. É por ele que o motor distingue "a origem
     * respondeu" de "a origem não respondeu", e é ele que libera o comprovante sintético: sem o
     * campo, o job não gerava documento nenhum para estas fontes e o cliente pagava R$ 1,00 por um
     * texto de chat que não dá para arquivar nem anexar a parecer.
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'indisponivel' || isset($raw['_motivo'])) {
            return $this->bloco(array_filter([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? 'Não consultado.',
                // 🔴 Falha que o cliente não resolve sozinho (assinatura nossa vencida, origem
                // fora) acende o botão de falar com o administrador no card. Sem ele o cliente
                // lê a explicação e não tem para onde ir — foi o lote 629: a tela mandava tentar
                // de novo em alguns minutos sobre algo que só voltava com um pagamento nosso.
                'contato_suporte' => ! empty($raw['contato_suporte']),
            ]));
        }

        // Alvo sem ficha é RESPOSTA, não falha: apagar isso faria o usuário pagar de novo pela
        // mesma pergunta que já foi respondida com "não achei".
        if ($status === 'nao_encontrado') {
            return $this->bloco([
                'status' => 'Negativa',
                'status_consulta' => 'NAO_ENCONTRADO',
                'nada_consta' => true,
                'mensagem' => $this->mensagemNaoEncontrado(),
            ]);
        }

        if ($status !== 'sucesso') {
            return $this->bloco([
                'status' => 'NAO_CONSULTADA',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => 'A consulta não pôde ser concluída.',
            ]);
        }

        $estruturado = is_array($raw['estruturado'] ?? null) ? $raw['estruturado'] : [];

        return $this->bloco($this->mapearSucesso($estruturado) + ['status_consulta' => 'SUCESSO']);
    }

    protected function documento(array $alvo): string
    {
        return Documento::normalizar((string) ($alvo['cpf'] ?? $alvo['documento'] ?? '')) ?? '';
    }

    protected function validadaParaPublico(): bool
    {
        return in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    /** Texto terminal específico da pergunta feita por cada comando. */
    protected function mensagemNaoEncontrado(): string
    {
        return 'A origem não tem ficha para este documento.';
    }

    protected function bloco(array $dados): array
    {
        return [
            $this->chave() => $dados,
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
