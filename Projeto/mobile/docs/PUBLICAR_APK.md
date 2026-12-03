# Gerar o APK e publicar (Checkpoint 4 — item 5.2)

## 1. Gerar o APK
**Opção simples (recomendada para a entrega):**
1. Android Studio → menu **Build → Build Bundle(s) / APK(s) → Build APK(s)**.
2. Ao terminar, clique em **locate** no aviso. O arquivo fica em `app/build/outputs/apk/debug/app-debug.apk`.
3. Renomeie para `Fluxo-v1.0.0.apk`.

**Opção assinada (release):** Build → **Generate Signed App Bundle / APK** → APK → crie uma keystore
(guarde o arquivo `.jks` e as senhas fora do repositório) → escolha **release**.

## 2. Publicar para download (GitHub Releases)
1. No repositório do projeto: **Releases → Draft a new release**.
2. Tag: `v1.0.0` · Título: `Fluxo — App Android v1.0.0`.
3. Arraste o `.apk` para a área **Attach binaries**.
4. **Publish release**. O link da release é o "download na nuvem" pedido no checkpoint.
5. Teste: abra o link no celular, baixe e instale (permitir fontes desconhecidas).

## 3. Subir o código (item 5.5)
Coloque a pasta do app em `Projeto/mobile/` do repositório (precisa de permissão de escrita):
```
git clone https://github.com/EduCafilista/Fluxo-Bank.git
cd Fluxo-Bank
mkdir -p Projeto/mobile
# copie o conteúdo de FluxoApp/ para Projeto/mobile/
git add Projeto/mobile
git commit -m "feat(mobile): app Android nativo (Java) do Fluxo"
git push
```
Inclua também o manual do usuário em `Documentacao/` (exportar do doc em Word ou PDF).

## 4. Antes de apresentar
- Acorde a API: abra `https://fluxo-api-w858.onrender.com/api/v1/health` no navegador (leva até 1 min).
- Tenha 2 contas criadas (origem e destino) e uma chave Pix na conta de destino.
- Confirme que a conta de origem tem saldo para demonstrar a transferência.
