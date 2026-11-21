---
status: em-andamento
atualizado: 2026-10-14
owner: OficialData
tags: [provedor, openai, smoke, ledger]
---

# OpenAI — ledger de smokes (append-only)

Toda chamada paga de descoberta entra aqui. **Nunca reescrever linha** — medição nova entra no fim.

| Data | Produto | Alvo | Resultado | Custo | Conclusão |
|---|---|---|---|---|---|
| 2026-09-26 | `text-embedding-3-small`, 1024 d | 2 000 ementas de acórdãos cíveis do STJ (2025) + 5 casos de consulta | 200 OK, 933 132 tokens, 37 s | US$ 0,019 | Busca semântica funciona em português jurídico; ver qualidade em [medição](../../produtos/jurisprudencia/medicao-2026-09.md#embeddings) |
| 2026-09-27 | 7 modelos de chat (`gpt-5-nano`, `gpt-5.6-luna`, `gpt-5.4-nano`, `gpt-5-mini`, `gpt-5.4-mini`, `gpt-5.4`, `gpt-4o-mini`), saída JSON estrita | 30 acórdãos STJ 2025, 10 por `teor` (Negando, Não Conhecendo, Concedendo), 12 mil caracteres cada | 210 chamadas, 0 erro, ~3 000 tokens de entrada por acórdão | ~US$ 0,52 | `gpt-5.6-luna` iguala o `gpt-5.4` a 1/15 do custo; tabela em [catálogo](catalogo.md) |
| 2026-10-14 | `gpt-4o-mini-transcribe`, áudio OGG, idioma `pt` | 2 áudios do lead José, transcrição expressamente autorizada para envio à OpenAI | 2 × HTTP 200; 129.398 bytes; 775 tokens (593 entrada, sendo 521 áudio e 72 texto; 182 saída) | Valor monetário não apurado; consumo devolvido pela API registrado | Tokens/API e explicação das 100 ordinárias; confirmou foco em matrículas e consultas das partes. Mídia só em memória; texto privado em `assets-privados/comercial/propostas-historicas/jose-vitor/JOSE-VITOR__Jose-Audios-transcritos-2026-10-14.txt` |
| 2026-11-12 | `gpt-6-luna` via `/responses`, assistente IA (`ConversaAssistente::responder`), 1 turno autorizado pelo Felipe | Conversa nova #22 (usuário 1) com só a frase do botão de roteiro: `Quero seguir o roteiro "Futuro sócio" para uma empresa.` | 2 × HTTP 200 (rodada com ferramenta 2.604/36 tokens + texto final 5.329/375); 8,9 s no total | Valor monetário não apurado (preço do `gpt-6-luna` não está no catálogo) | A frase do clique basta sem histórico: o modelo chamou `roteiro_consulta` com `socio_futuro`/PJ e perguntou o estado. Texto final ainda despeja nomes de fontes e indisponibilidades, e pede "clique em consultar" junto da pergunta da UF |
| 2026-11-12 | `gpt-6-luna` via `/responses`, assistente IA, 2º turno autorizado pelo Felipe (depois do ajuste da orientação do `roteiro_consulta` sem UF) | Conversa nova #23 (usuário 1), mesma frase do botão: `Quero seguir o roteiro "Futuro sócio" para uma empresa.` | 2 × HTTP 200 (2.616/36 + 5.209/145 tokens); 6,8 s no total | Valor monetário não apurado | Duas frases: o roteiro está no cartão com as fontes que não dependem do estado já marcadas, e a pergunta do estado (com o tribunal de processos e certidões). Sem nomes de fonte, sem indisponíveis e sem pedido de clique. Saída 145 tokens contra 375 do 1º turno. Só sobrou "a empresa mora", corrigido no texto para PJ (sede/atua/bens), sem novo turno |
| 2026-11-12 | `gpt-6-luna` via `/responses`, assistente IA, 3º turno autorizado pelo Felipe | Conversa #23 (usuário 1), resposta `SP` à pergunta do estado do turno anterior | 2 × HTTP 200 (2.716/36 + 6.094/272 tokens); 7,8 s no total | Valor monetário não apurado | O modelo chamou `roteiro_consulta` de novo com `uf=SP` (o guarda "Já na tela" deixou passar, cartão diferente). Texto em 3 linhas: 3 fontes pelo nome (participação societária, score PJ, processos TJSP e-SAJ/eproc), falta o CNPJ, protestos indisponível, não aplicáveis, relatório e o pedido de clique. Segue a orientação; ainda cita os não aplicáveis sem ninguém perguntar |
