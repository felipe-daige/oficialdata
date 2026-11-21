import pathlib
import subprocess
import tempfile
import unittest
import fitz


class DocumentoSemRequerenteTest(unittest.TestCase):
    def test_remove_identificacao_preserva_conteudo_e_original(self):
        with tempfile.TemporaryDirectory() as pasta:
            origem = pathlib.Path(pasta) / "original.pdf"
            saida = pathlib.Path(pasta) / "entrega.pdf"
            pdf = fitz.open()
            for _ in range(2):
                pagina = pdf.new_page()
                pagina.insert_text((50, 100), "REGISTRO E PROPRIETARIO PRESERVADOS")
                pagina.insert_text((50, 800), "SOLICITADO POR: TESTE CPF/CNPJ: 123 DATA: 30/10/2026")
            pdf.save(origem)
            original = origem.read_bytes()
            subprocess.run(["python3", "app/Services/Consultas/Cartorio/ocultar_requerente.py", str(origem), str(saida)], check=True)
            with fitz.open(saida) as resultado:
                self.assertEqual(len(resultado), 2)
                for pagina in resultado:
                    self.assertNotIn("SOLICITADO", pagina.get_text())
                    self.assertNotIn("123", pagina.get_text())
                    self.assertIn("REGISTRO E PROPRIETARIO PRESERVADOS", pagina.get_text())
            self.assertEqual(original, origem.read_bytes())
            sem_linha = saida.read_bytes()
            subprocess.run(["python3", "app/Services/Consultas/Cartorio/ocultar_requerente.py", str(saida), str(origem)], check=True)
            self.assertEqual(sem_linha, origem.read_bytes())


if __name__ == "__main__":
    unittest.main()
