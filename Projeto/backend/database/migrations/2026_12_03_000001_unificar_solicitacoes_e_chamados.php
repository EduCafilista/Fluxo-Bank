<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chamados_suporte', function (Blueprint $table) {
            $table->string('tipo', 40)->default('SUPORTE')->index();
            $table->foreignId('conta_id')->nullable()->constrained('contas')->nullOnDelete();
            $table->foreignId('cartao_id')->nullable()->constrained('cartoes')->nullOnDelete();
            $table->text('dados_atuais')->nullable();
            $table->text('dados_solicitados')->nullable();
            $table->text('historico')->nullable();
            $table->string('decisao', 12)->nullable()->index();
            $table->foreignId('decidida_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decidida_em')->nullable();
        });

        // Uma pendência por titular/tipo/cartão; repetição idêntica usa o mesmo
        // protocolo. As colunas pessoais são cifradas pelo cast do modelo.
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX chamados_solicitacao_pendente_unique
                ON public.chamados_suporte (user_id, tipo, COALESCE(cartao_id, 0))
                WHERE tipo <> 'SUPORTE' AND decisao IS NULL AND status IN ('ABERTO', 'EM_ATENDIMENTO');
            ALTER TABLE public.chamados_suporte ADD CONSTRAINT chamados_tipo_check CHECK (
                tipo IN ('SUPORTE', 'ALTERACAO_CADASTRAL', 'LIMITE_PIX', 'LIMITE_CARTAO', 'DESBLOQUEIO_CONTA', 'ENCERRAMENTO_CONTA')
            );
            ALTER TABLE public.chamados_suporte ADD CONSTRAINT chamados_decisao_check CHECK (
                (tipo = 'SUPORTE' AND decisao IS NULL AND decidida_em IS NULL)
                OR (tipo <> 'SUPORTE' AND (
                    (decisao IS NULL AND decidida_em IS NULL AND status IN ('ABERTO', 'EM_ATENDIMENTO'))
                    OR (decisao IS NOT NULL AND decisao IN ('APROVADA', 'RECUSADA') AND decidida_em IS NOT NULL AND status = 'RESOLVIDO')
                ))
            );

            CREATE OR REPLACE FUNCTION public.fn_auditoria_proteger_integral(dados jsonb)
            RETURNS jsonb LANGUAGE sql IMMUTABLE AS $fn$
                SELECT CASE WHEN dados IS NULL THEN NULL ELSE
                    (SELECT COALESCE(jsonb_object_agg(k,
                        CASE
                            WHEN lower(k) ~ '(password|senha|token|secret|segredo|codigo|cvv|authorization|api_key|chave_privada|pin|otp|hash|salt|payload|remember|session)'
                                OR lower(k) IN ('dados_atuais','dados_solicitados','historico')
                                THEN to_jsonb('[PROTEGIDO]'::text)
                            WHEN lower(k) IN ('cpf','cnpj','email','numero_cartao','cartao','documento','valor_chave','telefone','celular','phone',
                                'descricao','mensagem','motivo','motivo_recusa_abertura','resposta','endereco','endereco_entrega','representante_legal',
                                'nome','name','razao_social','data_nascimento','estabelecimento','assunto','erro',
                                'user_agent','ip_address','payload_operacao','numero','numero_conta')
                                THEN to_jsonb('[MASCARADO]'::text)
                            WHEN jsonb_typeof(v) IN ('object','array')
                                THEN to_jsonb('[PROTEGIDO]'::text)
                            ELSE v END), '{}'::jsonb)
                       FROM jsonb_each(dados) AS x(k,v))
                END;
            $fn$;

            CREATE OR REPLACE FUNCTION public.fn_auditoria_sanitizar(dados jsonb)
            RETURNS jsonb LANGUAGE sql IMMUTABLE AS $fn$
                SELECT CASE jsonb_typeof(dados)
                    WHEN 'object' THEN (
                        SELECT COALESCE(jsonb_object_agg(k,
                            CASE
                                WHEN v = 'null'::jsonb THEN v
                                WHEN lower(k) ~ '(password|senha|token|secret|segredo|codigo|cvv|authorization|api_key|chave_privada|pin|otp|hash|salt|payload_emv|linha_digitavel)'
                                    OR lower(k) IN ('dados_atuais','dados_solicitados','historico')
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
        DB::unprepared('DROP INDEX IF EXISTS public.chamados_solicitacao_pendente_unique; ALTER TABLE public.chamados_suporte DROP CONSTRAINT chamados_tipo_check, DROP CONSTRAINT chamados_decisao_check;');
        Schema::table('chamados_suporte', function (Blueprint $table) {
            $table->dropConstrainedForeignId('conta_id');
            $table->dropConstrainedForeignId('cartao_id');
            $table->dropConstrainedForeignId('decidida_por');
            $table->dropColumn(['tipo', 'dados_atuais', 'dados_solicitados', 'historico', 'decisao', 'decidida_em']);
        });
        // A proteção do histórico de auditoria permanece ativa após rollback.
    }
};
