<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cartoes_virtuais', function (Blueprint $table) {
            $table->text('numero_cartao')->nullable();
            $table->text('cvv')->nullable();
        });
        Schema::table('chamados_suporte', function (Blueprint $table) {
            $table->foreignId('cartao_emitido_id')->nullable()->constrained('cartoes')->nullOnDelete();
            $table->unsignedBigInteger('limite_emissao_centavos')->nullable();
            $table->string('modalidade_emissao', 10)->nullable();
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE chamados_suporte DROP CONSTRAINT chamados_tipo_check;
            ALTER TABLE chamados_suporte ADD CONSTRAINT chamados_tipo_check CHECK (
                tipo IN ('SUPORTE', 'ALTERACAO_CADASTRAL', 'LIMITE_PIX', 'LIMITE_CARTAO', 'DESBLOQUEIO_CONTA', 'ENCERRAMENTO_CONTA')
                OR (tipo = 'EMISSAO_CARTAO' AND modalidade_emissao IS NOT NULL AND modalidade_emissao IN ('DEBITO', 'CREDITO'))
            );
            DROP INDEX public.chamados_solicitacao_pendente_unique;
            CREATE UNIQUE INDEX chamados_solicitacao_pendente_unique ON chamados_suporte (user_id, tipo, COALESCE(cartao_id, 0))
                WHERE tipo NOT IN ('SUPORTE', 'EMISSAO_CARTAO') AND decisao IS NULL AND status IN ('ABERTO', 'EM_ATENDIMENTO');
            CREATE UNIQUE INDEX chamados_emissao_pendente_unique ON chamados_suporte (conta_id, COALESCE(cartao_id, 0), modalidade_emissao)
                WHERE tipo = 'EMISSAO_CARTAO' AND decisao IS NULL AND status IN ('ABERTO', 'EM_ATENDIMENTO');

            CREATE OR REPLACE FUNCTION public.fn_auditoria_sanitizar(dados jsonb)
            RETURNS jsonb LANGUAGE sql IMMUTABLE AS $fn$
                SELECT CASE jsonb_typeof(dados)
                    WHEN 'object' THEN (
                        SELECT COALESCE(jsonb_object_agg(k,
                            CASE
                                WHEN v = 'null'::jsonb THEN v
                                WHEN lower(k) ~ '(password|senha|token|secret|segredo|codigo|cvv|authorization|api_key|chave_privada|pin|otp|hash|salt|payload_emv|linha_digitavel)'
                                    OR lower(k) IN ('dados_atuais','dados_solicitados','historico')
                                    OR (lower(k) = 'validade' AND dados ? 'numero_mascarado')
                                    OR (lower(k) = 'expira_em' AND dados ? 'cartao_fisico_id' AND dados ? 'gerado_em')
                                    THEN to_jsonb('[PROTEGIDO]'::text)
                                WHEN lower(k) IN (
                                    'cpf','cnpj','numero_cartao','cartao','documento','email','name','nome',
                                    'razao_social','representante_legal','data_nascimento','telefone','celular',
                                    'valor_chave','endereco','endereco_entrega','payload','data',
                                    'descricao','motivo','motivo_recusa_abertura','resposta','mensagem','assunto','erro','estabelecimento'
                                ) THEN to_jsonb('[MASCARADO]'::text)
                                ELSE public.fn_auditoria_sanitizar(v)
                            END), '{}'::jsonb)
                        FROM jsonb_each(dados) AS atributos(k,v)
                    )
                    WHEN 'array' THEN (
                        SELECT COALESCE(jsonb_agg(public.fn_auditoria_sanitizar(v) ORDER BY pos), '[]'::jsonb)
                        FROM jsonb_array_elements(dados) WITH ORDINALITY AS elementos(v,pos)
                    )
                    ELSE dados
                END;
            $fn$;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            UPDATE chamados_suporte SET tipo = 'SUPORTE', decisao = NULL, decidida_em = NULL, decidida_por = NULL
                WHERE tipo = 'EMISSAO_CARTAO';
            DROP INDEX public.chamados_emissao_pendente_unique;
            DROP INDEX public.chamados_solicitacao_pendente_unique;
            CREATE UNIQUE INDEX chamados_solicitacao_pendente_unique ON chamados_suporte (user_id, tipo, COALESCE(cartao_id, 0))
                WHERE tipo <> 'SUPORTE' AND decisao IS NULL AND status IN ('ABERTO', 'EM_ATENDIMENTO');
            ALTER TABLE chamados_suporte DROP CONSTRAINT chamados_tipo_check;
            ALTER TABLE chamados_suporte ADD CONSTRAINT chamados_tipo_check CHECK (
                tipo IN ('SUPORTE', 'ALTERACAO_CADASTRAL', 'LIMITE_PIX', 'LIMITE_CARTAO', 'DESBLOQUEIO_CONTA', 'ENCERRAMENTO_CONTA')
            );
        SQL);
        Schema::table('chamados_suporte', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cartao_emitido_id');
            $table->dropColumn(['limite_emissao_centavos', 'modalidade_emissao']);
        });
        Schema::table('cartoes_virtuais', function (Blueprint $table) {
            $table->dropColumn(['numero_cartao', 'cvv']);
        });
        // A proteção de dados na trilha de auditoria permanece após rollback.
    }
};
