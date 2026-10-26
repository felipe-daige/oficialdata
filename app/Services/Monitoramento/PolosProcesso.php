<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Support\Documento;

/**
 * Lê os polos do processo — que o e-SAJ entrega como mapa de abreviação → texto corrido.
 *
 * Shape real da fonte (medido no acervo de produção):
 *
 *     ["reqdo" => "Usina Conquista do Pontal S/A Advogado:  Luiz Felipe Lelis Costa   Advogada: …",
 *      "reqte" => "Grazielli Aparecida Ruano Perez Advogado:  Luiz Claúdio Ubida de Souza"]
 *
 * Dois problemas: a CHAVE varia com a classe processual (autor/reqte/exeqte/embargte…) e o VALOR
 * traz nome da parte e advogados grudados num campo só.
 *
 * Serve para pré-preencher o cálculo de atualização a partir do processo. Por isso a regra dura:
 * **abreviação que não está no vocabulário não vira parte**. Preencher "parte ré" com o palpite
 * errado num documento que vai para o cliente final é pior do que deixar o campo vazio — vazio o
 * advogado corrige; errado ele assina.
 *
 * Spec: docs/verticais/advocacia/feats/calculo-judicial-no-processo.md
 */
class PolosProcesso
{
    /**
     * Memo do índice do cadastro, por usuário. Vive só o tempo da request (o serviço não é
     * singleton) — não é cache entre requisições, é anti-N+1 dentro de uma.
     *
     * @var array<int, array<string, array{tipo:string,id:int,nome:string,documento:?string,chave:string}>>
     */
    private array $indicePorUsuario = [];

    /** Prefixos do polo ATIVO. Comparados contra a chave normalizada (sem acento, minúscula). */
    private const ATIVO = [
        // `poloativo` é a chave do PJe/TRT (`polo_ativo`), normalizada sem underscore.
        'poloativo', 'ativo',
        'autor', 'reqte', 'requerente', 'exeqte', 'exequente', 'embargte', 'embargante',
        'apelante', 'agravante', 'impetrante', 'credor', 'promovente', 'reclamante',
        'recorrente', 'querelante', 'suscitante', 'inventariante',
    ];

    /** Prefixos do polo PASSIVO. */
    private const PASSIVO = [
        'polopassivo', 'passivo',
        'reu', 'reqdo', 'requerido', 'exectdo', 'executado', 'embargdo', 'embargado',
        'apelado', 'agravado', 'impetrado', 'devedor', 'promovido', 'reclamado',
        'recorrido', 'querelado', 'suscitado', 'indiciado', 'denunciado',
    ];

    /** Nome da parte do polo ativo, sem os advogados. Null quando a fonte não declarou. */
    public function autora(Processo $processo): ?string
    {
        return $this->primeiro($processo, self::ATIVO);
    }

    /** Nome da parte do polo passivo, sem os advogados. */
    public function re(Processo $processo): ?string
    {
        return $this->primeiro($processo, self::PASSIVO);
    }

    /** Papel que o tribunal publicou → como ele aparece na frase "o cliente é …". */
    private const PAPEL_LEGIVEL = [
        'ativo' => 'polo ativo', 'poloativo' => 'polo ativo', 'autor' => 'autor', 'reqte' => 'requerente', 'requerente' => 'requerente',
        'exeqte' => 'exequente', 'exequente' => 'exequente', 'embargte' => 'embargante', 'embargante' => 'embargante',
        'apelante' => 'apelante', 'agravante' => 'agravante', 'impetrante' => 'impetrante', 'credor' => 'credor',
        'promovente' => 'promovente', 'reclamante' => 'reclamante', 'recorrente' => 'recorrente',
        'querelante' => 'querelante', 'suscitante' => 'suscitante', 'inventariante' => 'inventariante',
        'passivo' => 'polo passivo', 'polopassivo' => 'polo passivo', 'reu' => 'réu', 'reqdo' => 'requerido', 'requerido' => 'requerido',
        'exectdo' => 'executado', 'executado' => 'executado', 'embargdo' => 'embargado', 'embargado' => 'embargado',
        'apelado' => 'apelado', 'agravado' => 'agravado', 'impetrado' => 'impetrado', 'devedor' => 'devedor',
        'promovido' => 'promovido', 'reclamado' => 'reclamado', 'recorrido' => 'recorrido', 'querelado' => 'querelado',
        'suscitado' => 'suscitado', 'indiciado' => 'indiciado', 'denunciado' => 'denunciado',
    ];

    /**
     * De que lado o CLIENTE está, e quem está do outro (coluna "Contra" do acervo por cliente).
     *
     * Casa pelo nome comparável (sem acento, pontuação e sufixo societário), igual ou contido no
     * outro quando o menor tem ao menos duas palavras. Sem casamento seguro devolve null e a tela
     * mostra as duas partes, como na lista: chutar o lado erraria o papel do cliente.
     *
     * @return array{papel: string, frase: string, contra: ?string, outros: int}|null
     */
    public function ladoDoCliente(Processo $processo, string $nomeCliente): ?array
    {
        $alvo = $this->comparavel($nomeCliente);
        if ($alvo === '') {
            return null;
        }

        $itens = array_values(array_filter($this->legiveis($processo), fn ($i) => $i['polo'] !== null));
        $doCliente = null;

        foreach ($itens as $item) {
            $nome = $this->comparavel($item['nome']);
            $menor = strlen($nome) <= strlen($alvo) ? $nome : $alvo;
            $casa = $nome === $alvo
                || (str_word_count($menor) >= 2 && (str_contains($nome, $alvo) || str_contains($alvo, $nome)));

            if ($nome !== '' && $casa) {
                $doCliente = $item;
                break;
            }
        }

        if ($doCliente === null) {
            return null;
        }

        $outroLado = array_values(array_filter($itens, fn ($i) => $i['polo'] !== $doCliente['polo']));
        $papel = self::PAPEL_LEGIVEL[$this->normalizar($doCliente['papel'])] ?? mb_strtolower($doCliente['papel']);

        return [
            'papel' => $papel,
            // O PJe só diz o polo, não o papel: "está no polo ativo" em vez de "é polo ativo".
            'frase' => str_starts_with($papel, 'polo ') ? 'o cliente está no '.$papel : 'o cliente é '.$papel,
            'contra' => $outroLado[0]['nome'] ?? null,
            'outros' => max(0, count($outroLado) - 1),
        ];
    }

    /**
     * Polos legíveis: papel, nome da parte e advogados separados.
     *
     * O card de Partes mostrava o texto cru da fonte, com nome e advogados grudados numa linha só —
     * 47 dos 67 polos do acervo têm advogado colado. Separar é ganho de leitura que não depende de
     * documento nenhum.
     *
     * @return list<array{papel:string,nome:string,advogados:list<string>,polo:?string}>
     */
    public function legiveis(Processo $processo): array
    {
        $itens = [];

        foreach ((array) ($processo->polos ?? []) as $papel => $valor) {
            // Duas formas na mesma coluna: o e-SAJ manda TEXTO corrido ("Fulano Advogado: …") e o
            // PJe/TRT manda LISTA de objetos (`[{nome, tipo, representantes[]}]`). Ignorar a
            // segunda deixava o card de Partes vazio em todo processo trabalhista — e o prefill do
            // cálculo escrevia parte em branco. `PersistenciaProcessos::poloEmTexto` já tratava as
            // duas; os dois leitores da mesma coluna precisam concordar.
            foreach ($this->normalizarValor($valor) as $texto) {
                $normalizado = $this->normalizar((string) $papel);

                $itens[] = [
                    'papel' => (string) $papel,
                    'nome' => $this->semAdvogados($texto) ?? trim($texto),
                    'advogados' => $this->advogados($texto),
                    // Só classifica o que está no vocabulário — papel desconhecido fica sem polo
                    // em vez de ser chutado para um dos lados. `polo_ativo`/`polo_passivo` do PJe
                    // entram pelo próprio nome da chave.
                    'polo' => match (true) {
                        in_array($normalizado, self::ATIVO, true) => 'ativo',
                        in_array($normalizado, self::PASSIVO, true) => 'passivo',
                        default => null,
                    },
                ];
            }
        }

        return $itens;
    }

    /**
     * Um polo em uma ou mais linhas de texto, seja qual for a forma que a fonte usou.
     *
     * @return list<string>
     */
    private function normalizarValor(mixed $valor): array
    {
        if (is_string($valor)) {
            // O PJe 1.x (TJMG/TJCE/TRF1) publica documento e papel depois do nome, com
            // advogados intercalados: "Empresa - CNPJ: … (AUTOR), Ana - OAB … (ADVOGADO)".
            if (preg_match('/\s-\s(?:CPF|CNPJ):/u', $valor)) {
                return $this->linhasPjeLegado($valor);
            }

            return array_values(array_filter(array_map('trim', explode('|', $valor)), fn ($v) => $v !== ''));
        }

        if (! is_array($valor)) {
            return [];
        }

        $linhas = [];

        foreach ($valor as $parte) {
            // Objeto do PJe: o nome está em `nome`; os representantes viram a linha de advogados,
            // que é exatamente o que `advogados()` extrairia do texto do e-SAJ.
            if (is_array($parte)) {
                $nome = trim((string) ($parte['nome'] ?? ''));

                if ($nome === '') {
                    continue;
                }

                $representantes = array_filter(array_map(
                    fn ($r) => trim((string) (is_array($r) ? ($r['nome'] ?? '') : $r)),
                    (array) ($parte['representantes'] ?? []),
                ));

                $linhas[] = $representantes === []
                    ? $nome
                    : $nome.' Advogado: '.implode(' Advogado: ', $representantes);

                continue;
            }

            // `|` separa LITISCONSORTES na mesma célula — é como a ficha do eproc empilha os três
            // autores de um polo. Sem o corte, o card de Partes mostrava "A | B | C" como se fosse
            // o nome de UMA parte, e a comparação de partes tratava o trio como um nome só.
            foreach (explode('|', (string) $parte) as $texto) {
                $texto = trim($texto);

                if ($texto !== '') {
                    $linhas[] = $texto;
                }
            }
        }

        return $linhas;
    }

    /** @return list<string> */
    private function linhasPjeLegado(string $valor): array
    {
        $linhas = [];
        foreach (preg_split('/(?<=\))\s*,\s*/u', $valor) ?: [] as $item) {
            $nome = trim(preg_replace('/\s+-\s+(?:CPF|CNPJ|OAB)\b.*$/u', '', $item));
            if ($nome === '') {
                continue;
            }
            if (preg_match('/\(ADVOGAD[OA]\)/iu', $item)) {
                if ($linhas !== []) {
                    $linhas[array_key_last($linhas)] .= ' Advogado: '.$nome;
                }
            } else {
                $linhas[] = $nome;
            }
        }

        return $linhas;
    }

    /**
     * Os NOMES das partes, comparáveis, sem rótulo e sem advogado.
     *
     * 🔴 É o que separa "mudou a parte" de "mudou a leitura". A linha da relação chama todo mundo
     * de `autor`/`reu`; a ficha do mesmo processo nomeia o polo pela classe (`exequente`,
     * `requerido`, `embargante`) e ainda lista perito e litisconsorte. Comparando ROTULADO, a
     * mesma gente em vocabulário diferente virava alteração de partes — 1.145 numa noite, na
     * reconsulta da CEMIG em 2026-09-16.
     *
     * Vive aqui, e não na persistência, porque quem sabe ler polo é esta classe: o card de Partes,
     * o prefill do cálculo e o diff precisam concordar sobre quem é parte (memory
     * `feedback-fonte-unica-entre-features`).
     *
     * @return list<string>
     */
    public function nomesComparaveis(mixed $polos): array
    {
        $nomes = [];

        foreach ((array) $polos as $valor) {
            foreach ($this->normalizarValor($valor) as $texto) {
                $nome = $this->comparavel($this->semAdvogados($texto) ?? '');

                if ($nome !== '') {
                    $nomes[$nome] = true;
                }
            }
        }

        return array_keys($nomes);
    }

    /**
     * Advogados listados no texto do polo.
     *
     * O e-SAJ separa por `Advogado:` / `Advogada:` e usa espaços múltiplos como delimitador — não
     * há separador estável entre um advogado e o próximo, então o corte é no próprio marcador.
     *
     * @return list<string>
     */
    public function advogados(?string $texto): array
    {
        $texto = trim(preg_replace('/\s+/u', ' ', (string) $texto));

        if ($texto === '') {
            return [];
        }

        // O primeiro pedaço é o nome da parte, não advogado — por isso o array_slice.
        $partes = preg_split('/\s*Advogad[oa]s?\s*:\s*/iu', $texto);

        return array_values(array_filter(
            array_map('trim', array_slice($partes ?: [], 1)),
            fn (string $nome) => $nome !== '',
        ));
    }

    /**
     * Cliente ou participante do usuário cujo nome bate com o do polo.
     *
     * **Match ÚNICO obrigatório.** Duas correspondências ⇒ null, nunca a primeira. É a mesma regra
     * do `CnpjMascaradoResolver`: nome não é chave, e apontar a ficha errada num processo judicial
     * é pior do que não apontar nenhuma — o usuário confiaria no vínculo para decidir o que fazer.
     *
     * O `documento` viaja junto porque é ele — e não o nome — que habilita consultar a parte: o
     * polo chega do e-SAJ sem CPF/CNPJ, e o cadastro é o único lugar onde esse dado existe.
     *
     * @return array{tipo:string,id:int,nome:string,documento:?string}|null
     */
    public function noCadastro(int $userId, string $nome): ?array
    {
        $chave = $this->comparavel($nome);

        if (mb_strlen($chave) < 6) {
            // Nome curto demais casa com qualquer coisa ("Silva", "Banco"). Melhor não oferecer.
            return null;
        }

        $achados = array_filter(
            $this->indiceDoCadastro($userId),
            fn (array $registro) => $registro['chave'] === $chave,
        );

        return count($achados) === 1 ? \Illuminate\Support\Arr::except(reset($achados), ['chave']) : null;
    }

    /**
     * Índice nome-comparável → parte, construído UMA vez por request.
     *
     * `noCadastro()` é chamado por polo (um processo tem 2 a 4), e sem memo cada chamada hidratava
     * o cadastro inteiro do usuário — num escritório com 5.000 participantes, 20.000 models numa
     * única renderização de tela, só para comparar strings.
     *
     * @return array<string, array{tipo:string,id:int,nome:string,documento:?string,chave:string}>
     */
    private function indiceDoCadastro(int $userId): array
    {
        if (isset($this->indicePorUsuario[$userId])) {
            return $this->indicePorUsuario[$userId];
        }

        $indice = [];

        // `clientes` tem `nome`; `participantes` NÃO — selecionar coluna inexistente derruba a
        // query inteira, então cada modelo traz o seu conjunto.
        $fontes = [
            ['cliente', \App\Models\Cliente::class, ['id', 'razao_social', 'nome_fantasia', 'nome', 'documento']],
            ['participante', \App\Models\Participante::class, ['id', 'razao_social', 'nome_fantasia', 'documento']],
        ];

        foreach ($fontes as [$tipo, $modelo, $colunas]) {
            foreach ($modelo::where('user_id', $userId)->get($colunas) as $registro) {
                foreach ([$registro->razao_social ?? null, $registro->nome ?? null, $registro->nome_fantasia ?? null] as $candidato) {
                    if ($candidato && ($chave = $this->comparavel($candidato)) !== '') {
                        $indice[$tipo.':'.$registro->id] = [
                            'tipo' => $tipo,
                            'id' => $registro->id,
                            'nome' => trim((string) ($registro->razao_social ?: (($registro->nome ?? null) ?: $registro->nome_fantasia))),
                            'documento' => self::documentoConsultavel($registro->documento ?? null),
                            'chave' => $chave,
                        ];

                        break;
                    }
                }
            }
        }

        return $this->indicePorUsuario[$userId] = $indice;
    }

    /**
     * Só dígitos, e só quando é CPF ou CNPJ completo.
     *
     * Documento truncado, mascarado (`***.456.789-**`) ou vazio não endereça consulta nenhuma —
     * mandá-lo adiante ofereceria um botão que cobra e volta sem resultado. Sem documento válido a
     * parte fica sem botão, que é a regra da F4.
     */
    private static function documentoConsultavel(mixed $documento): ?string
    {
        $digitos = Documento::normalizar((string) ($documento ?? '')) ?? '';

        return in_array(strlen($digitos), [11, 14], true) ? $digitos : null;
    }

    /**
     * Nome comparável: maiúsculas, sem acento, sem pontuação e sem sufixo societário.
     *
     * `Via Allegro Veiculos e Pecas Ltda` e `VIA ALLEGRO VEICULOS E PECAS LTDA.` são a mesma
     * empresa; sem normalizar, nenhum match aconteceria e a feature seria inútil na prática.
     */
    private function comparavel(string $nome): string
    {
        $nome = mb_strtoupper(trim($nome));
        $nome = strtr($nome, [
            'Á' => 'A', 'À' => 'A', 'Ã' => 'A', 'Â' => 'A', 'É' => 'E', 'Ê' => 'E',
            'Í' => 'I', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ú' => 'U', 'Ç' => 'C',
        ]);
        $nome = preg_replace('/[^A-Z0-9 ]/', ' ', $nome) ?? '';
        // Sufixo societário não distingue empresa e some conforme quem digitou.
        $nome = preg_replace('/\b(LTDA|ME|EPP|EIRELI|SA|S A|S\/A)\b/', ' ', $nome) ?? '';

        return trim(preg_replace('/\s+/', ' ', $nome) ?? '');
    }

    /**
     * Remove a cauda de advogados do texto do polo.
     *
     * O corte é no primeiro `Advogad…` (cobre Advogado/Advogada/Advogados/Advogadas de uma vez);
     * o e-SAJ separa por espaços múltiplos, não por delimitador estável.
     */
    public function semAdvogados(?string $texto): ?string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', (string) $texto));

        if ($texto === '') {
            return null;
        }

        if (preg_match('/^(.*?)\s*Advogad/iu', $texto, $m) === 1) {
            $texto = trim($m[1]);
        }

        return $texto !== '' ? $texto : null;
    }

    /**
     * @param  list<string>  $vocabulario
     */
    private function primeiro(Processo $processo, array $vocabulario): ?string
    {
        foreach ((array) ($processo->polos ?? []) as $papel => $valor) {
            if (! in_array($this->normalizar((string) $papel), $vocabulario, true)) {
                continue;
            }

            // Mesma tolerância de forma do `legiveis()`: texto do e-SAJ ou lista de objetos do PJe.
            foreach ($this->normalizarValor($valor) as $texto) {
                $nome = $this->semAdvogados($texto);

                if ($nome !== null) {
                    return $nome;
                }
            }
        }

        return null;
    }

    /**
     * Papel publicado → por extenso ("embargte" → "embargante", "polo_ativo" → "polo ativo").
     * Null fora do vocabulário. Aceita o gênero entre parênteses do PJe ("REQUERIDO(A)").
     */
    public static function papelLegivel(string $papel): ?string
    {
        $papel = (string) preg_replace('/\((?:a|o|as|os)\)\s*$/iu', '', trim($papel));

        return self::PAPEL_LEGIVEL[self::normalizar($papel)] ?? null;
    }

    /** Chave comparável: minúscula, sem acento e sem pontuação (`Exectdo.` → `exectdo`). */
    private static function normalizar(string $papel): string
    {
        $papel = mb_strtolower(trim($papel));
        $papel = strtr($papel, [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a',
            'é' => 'e', 'ê' => 'e', 'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
        ]);

        return preg_replace('/[^a-z]/', '', $papel) ?? '';
    }
}
