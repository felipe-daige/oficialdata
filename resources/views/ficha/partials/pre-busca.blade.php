{{-- Na área, o clique limita a chance de exibir saldo e pedidos antigos. Links de uso único ficam fora da pré-busca. --}}
<script type="speculationrules">
{"prefetch": [
  {"source": "document", "eagerness": "moderate", "where": {"and": [
    {"href_matches": "/*"},
    {"not": {"href_matches": ["/app/*", "/entrar/*", "/senha/*", "/convite/*", "/pedidos/*", "/documentos/cartorios/*", "/documentos/*/cotacao/*"]}},
    {"not": {"selector_matches": "[download], [target], [data-relatorio], .a-docs a"}}
  ]}},
  {"source": "document", "eagerness": "conservative", "where": {"and": [
    {"href_matches": "/app/*"},
    {"not": {"href_matches": "/app/sair"}},
    {"not": {"selector_matches": "[download], [target], [data-relatorio], .a-docs a"}}
  ]}}
]}
</script>
