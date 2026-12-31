-- Identificação da pessoa por conta (RG, filiação, estado civil), cifrada pela aplicação. 31/12/2026.
-- Rodar ANTES de publicar o código que lê a coluna. Compatível com a versão anterior. Reaplicável.
ALTER TABLE pessoas ADD COLUMN IF NOT EXISTS identificacao text;
