# Fluxo — App Android (Java)

App nativo Android (Java, Android Studio) que consome a API do Fluxo Bank
(`https://fluxo-api-w858.onrender.com/api/v1`).

## Como abrir
1. Android Studio (Koala ou mais novo) → **Open** → selecione esta pasta.
2. Use o JDK 17 ou superior para o Gradle, instale o Android SDK 34 e aguarde o **Gradle Sync** (precisa de internet).
3. Rode em emulador ou celular (Android 7.0+).

## Etapa 1 (esta)
Login (com 2FA), cadastro PF com validação (CPF, data, e-mail, senha) e tela inicial com saldo.

## Etapa 2
Extrato paginado (20 por página), transferência interna/Pix (por chave ou ID da conta, com
confirmação e validação de saldo) e gerenciamento de chaves Pix (listar, cadastrar, revogar).

## Etapa 3
Cartões (listar, solicitar físico, gerar virtual, bloquear/desbloquear, ajustar limite, compras on-line)
e Perfil e segurança (dados do usuário, bloquear/desbloquear a própria conta).

## Etapa 4 (entrega)
Ícone do app, guia para gerar o APK e publicar (`docs/PUBLICAR_APK.md`) e roteiro de apresentação
(`docs/ROTEIRO_APRESENTACAO.md`). O manual do usuário está em documento separado.

## Observações
- Na tela de login, **Esqueci minha senha** permite solicitar uma recuperação ou informar o código de seis dígitos fornecido pelo suporte. Após validar o código, informe e confirme a nova senha.
- Em **Perfil → Segurança e limites**, confirme a senha e o código recebido por e-mail para ativar o 2FA. O login tem uma opção para reenviar o código.
- **Solicitações e suporte** exibe a situação de abertura da conta PF ou PJ e os protocolos de alterações, limites, desbloqueio, encerramento e contestação. Acompanhe ali a resposta do atendimento.
- Em **Meus cartões**, acompanhe a emissão pelo protocolo. O cartão aparece depois que o administrador aprova e informa o limite. Toque no virtual ativo e confirme sua senha para consultar o número, a validade e o código de segurança simulados. A contestação de uma compra de débito fica vinculada ao lançamento.
- Em **Aviso de viagem**, toque em um aviso para ver os detalhes, editar ou excluir. Avisos vencidos e excluídos ficam disponíveis em **Ver histórico de avisos**.
- O Render gratuito "dorme": a 1ª chamada pode levar ~1 min. Acorde a API antes de apresentar
  abrindo `/api/v1/health` no navegador.
- Para trocar o servidor: `ApiClient.BASE_URL`.

## Visual
Tema Material 3 claro com paleta verde (cabeçalho em gradiente, cartões arredondados e ações rápidas na home).
Cores em `res/values/colors.xml`, estilos em `res/values/themes.xml`.
