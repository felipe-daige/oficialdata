<?php

namespace App\Services\Marketing;

use App\Support\TelefoneBr;

/**
 * Os modelos de mensagem prontos para uma pessoa específica.
 *
 * O painel não envia nada: monta o texto e abre o WhatsApp (`wa.me`) ou o cliente de e-mail de
 * quem clicou. Esta classe é só o preenchimento dos modelos de `config/marketing.php` com o que a
 * pessoa respondeu no cadastro.
 *
 * 🔴 Frase sem buraco: quando o cadastro não trouxe empresa ou objetivo, o modelo que depende
 * daquele campo é DESCARTADO em vez de renderizado com um espaço no meio — "consigo te mostrar
 * esse caminho" sem o objetivo é uma mensagem que ninguém manda.
 */
class MensagensMarketing
{
    public function __construct(private readonly MarketingClientesService $clientes) {}

    /**
     * @return array<int, array{slug:string,titulo:string,quando:string,texto:string,assunto:string,whatsapp:?string,mailto:string}>
     */
    public function paraCliente(object $cliente): array
    {
        $valores = $this->valores($cliente);
        $modelos = [];

        foreach ((array) config('marketing.modelos', []) as $modelo) {
            $personas = (array) ($modelo['personas'] ?? []);
            if ($personas !== [] && ! in_array((string) $cliente->persona, $personas, true)) {
                continue;
            }

            $texto = $this->preencher((string) ($modelo['texto'] ?? ''), $valores);
            $assunto = $this->preencher((string) ($modelo['assunto'] ?? 'OficialData'), $valores);

            if ($texto === null || $assunto === null) {
                continue;
            }

            $modelos[] = [
                'slug' => (string) $modelo['slug'],
                'titulo' => (string) $modelo['titulo'],
                'quando' => (string) ($modelo['quando'] ?? ''),
                'texto' => $texto,
                'assunto' => $assunto,
                'whatsapp' => TelefoneBr::linkWhatsapp($cliente->telefone, $texto),
                'mailto' => 'mailto:'.$cliente->email
                    .'?subject='.rawurlencode($assunto)
                    .'&body='.rawurlencode($texto."\n\n"),
            ];
        }

        return $modelos;
    }

    /** O primeiro modelo que serve para esta pessoa — o que os botões da lista usam. */
    public function padrao(object $cliente): ?array
    {
        return $this->paraCliente($cliente)[0] ?? null;
    }

    /** @return array<string,?string> */
    private function valores(object $cliente): array
    {
        $objetivo = $this->clientes->rotuloObjetivo($cliente->persona, $cliente->objetivo_inicial);
        $perfil = $cliente->persona ? $this->clientes->rotuloPersona($cliente->persona) : null;

        return [
            // "tudo bem" é o fallback do vocativo: "Olá, tudo bem!" continua sendo uma saudação,
            // e "Olá, !" denuncia o cadastro incompleto para o próprio cliente.
            '{primeiro_nome}' => trim((string) $cliente->name) ?: 'tudo bem',
            '{nome}' => trim($cliente->name.' '.$cliente->sobrenome) ?: null,
            '{empresa}' => trim((string) $cliente->empresa) ?: null,
            // O catálogo do cadastro entrega o rótulo capitalizado ("Avaliar um fornecedor") e
            // aqui ele entra no meio da frase.
            '{objetivo}' => $objetivo ? mb_strtolower(mb_substr($objetivo, 0, 1)).mb_substr($objetivo, 1) : null,
            '{perfil}' => $perfil !== '—' ? $perfil : null,
        ];
    }

    /** Devolve `null` quando o modelo pede um campo que esta pessoa não tem. */
    private function preencher(string $texto, array $valores): ?string
    {
        foreach ($valores as $chave => $valor) {
            if (! str_contains($texto, $chave)) {
                continue;
            }

            if ($valor === null || $valor === '') {
                return null;
            }

            $texto = str_replace($chave, $valor, $texto);
        }

        return $texto;
    }
}
