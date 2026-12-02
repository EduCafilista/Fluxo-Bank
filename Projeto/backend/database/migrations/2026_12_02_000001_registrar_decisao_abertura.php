<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contas', function (Blueprint $table) {
            $table->string('motivo_recusa_abertura', 190)->nullable();
            $table->foreignId('abertura_decidida_por')->nullable()->constrained('users')->nullOnDelete();
        });

        // A decisão fica disponível ao titular. O texto livre da recusa continua
        // mascarado nas trilhas central e física, inclusive nos snapshots integrais.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.fn_auditoria_proteger_integral(dados jsonb)
            RETURNS jsonb LANGUAGE sql IMMUTABLE AS $fn$
                SELECT CASE WHEN dados IS NULL THEN NULL ELSE
                    (SELECT COALESCE(jsonb_object_agg(k,
                        CASE
                            WHEN lower(k) ~ '(password|senha|token|secret|segredo|codigo|cvv|authorization|api_key|chave_privada|pin|otp|hash|salt|payload|remember|session)'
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
        Schema::table('contas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('abertura_decidida_por');
            $table->dropColumn('motivo_recusa_abertura');
        });

        // A regra de sanitização permanece para proteger o histórico existente.
    }
};
