"""Remove a identificação do solicitante em cópias de entrega, nunca no original."""
import re
import sys
import shutil
import fitz

documento = fitz.open(sys.argv[1])
if documento.needs_pass:
    if not documento.authenticate(""):
        raise ValueError("PDF protegido")
alterado = False
for pagina in documento:
    remover = False
    for bloco in pagina.get_text("dict")["blocks"]:
        for linha in bloco.get("lines", []):
            texto = "".join(span["text"] for span in linha["spans"])
            # Só a linha explicitamente identificada; nunca cortar uma faixa do registro.
            if re.match(r"^\s*SOLICITADO POR\s*:", texto, re.I):
                pagina.add_redact_annot(fitz.Rect(linha["bbox"]), fill=(1, 1, 1))
                remover = True
    if remover:
        pagina.apply_redactions(images=0)
        alterado = True
if alterado:
    documento.save(sys.argv[2], garbage=4, deflate=True)
else:
    shutil.copyfile(sys.argv[1], sys.argv[2])
documento.close()
