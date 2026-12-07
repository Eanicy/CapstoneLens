<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'poppler' => [
        'pdftoppm' => env('PDFTOPPM_BINARY'),
        'pdfinfo' => env('PDFINFO_BINARY'),
    ],

    'similarity' => [
        'python' => env('SIMILARITY_PYTHON', 'python'),
        'python_path' => env('SIMILARITY_PYTHONPATH'),
        'algorithm_version' => env('SIMILARITY_ALGORITHM_VERSION', 'lexical-v1'),
        'cnn_algorithm_version' => env('SIMILARITY_CNN_ALGORITHM_VERSION', 'scratch-cnn-v1'),
        'minilm_algorithm_version' => env('SIMILARITY_MINILM_ALGORITHM_VERSION', 'minilm-v1'),
        'default_backend' => env('SIMILARITY_BACKEND', 'minilm'),
        'cnn_experimental_enabled' => env('SIMILARITY_CNN_EXPERIMENTAL', true),
        'cnn_checkpoint' => env('SIMILARITY_CNN_CHECKPOINT', storage_path('app/retrieval-training/manuscript-3000-v2/task3-cnn-training/seed-123')),
        'minilm_model' => env('SIMILARITY_MINILM_MODEL', 'sentence-transformers/all-MiniLM-L6-v2'),
        'timeout' => env('SIMILARITY_TIMEOUT', 600),
        'request_timeout' => env('SIMILARITY_REQUEST_TIMEOUT', 600),
        'max_upload_kb' => env('SIMILARITY_UPLOAD_MAX_KB', 51200),
    ],

    'retrieval' => [
        'cnn_experimental_enabled' => env('RETRIEVAL_CNN_EXPERIMENTAL', false),
        'requested_encoder_backend' => env('RETRIEVAL_ENCODER_BACKEND', 'lexical'),
        'requested_reranker_backend' => env('RETRIEVAL_RERANKER_BACKEND', 'lexical'),
        'encoder_backend' => env('RETRIEVAL_CNN_EXPERIMENTAL', false) && in_array(env('RETRIEVAL_ENCODER_BACKEND', 'lexical'), ['lexical', 'cnn'], true)
            ? env('RETRIEVAL_ENCODER_BACKEND', 'lexical')
            : 'lexical',
        'reranker_backend' => env('RETRIEVAL_CNN_EXPERIMENTAL', false) && in_array(env('RETRIEVAL_RERANKER_BACKEND', 'lexical'), ['lexical', 'cnn', 'none'], true)
            ? env('RETRIEVAL_RERANKER_BACKEND', 'lexical')
            : 'lexical',
        'cnn_encoder_checkpoint' => env('CNN_ENCODER_CHECKPOINT', ''),
        'cnn_reranker_checkpoint' => env('CNN_RERANKER_CHECKPOINT', ''),
    ],

    'assessment' => [
        'enabled' => env('ASSESSMENT_LLM_ENABLED', true),
        'runtime' => env('ASSESSMENT_LLM_RUNTIME', 'llama.cpp'),
        'base_url' => env('ASSESSMENT_LLM_BASE_URL', 'http://127.0.0.1:8081/v1'),
        'model' => env('ASSESSMENT_LLM_MODEL', 'Qwen/Qwen3-1.7B'),
        'gguf_model' => env('ASSESSMENT_LLM_GGUF_MODEL', 'Qwen3-1.7B-Q4_K_M.gguf'),
        'context_tokens' => (int) env('ASSESSMENT_LLM_CONTEXT_TOKENS', 8192),
        'max_output_tokens' => (int) env('ASSESSMENT_LLM_MAX_OUTPUT_TOKENS', 1000),
        'temperature' => (float) env('ASSESSMENT_LLM_TEMPERATURE', 0),
        'generation_lock' => env('ASSESSMENT_LLM_GENERATION_LOCK', 'capstonelens-assessment-generation'),
        'timeout' => env('ASSESSMENT_LLM_TIMEOUT', 600),
        'research_reranker_enabled' => env('ASSESSMENT_RESEARCH_RERANKER_ENABLED', true),
        'research_rerank_limit' => (int) env('ASSESSMENT_RESEARCH_RERANK_LIMIT', 50),
        'research_rerank_timeout' => (int) env('ASSESSMENT_RESEARCH_RERANK_TIMEOUT', 120),
        'compression_enabled' => env('ASSESSMENT_COMPRESSION_ENABLED', true),
        // UTF-8 bytes conservatively bound text tokens for the byte-level Qwen tokenizer.
        // This is an evidence-only limit, not a guarantee for the entire prompt.
        'compression_max_bytes' => (int) env('ASSESSMENT_COMPRESSION_MAX_BYTES', 600),
    ],

    'openalex' => [
        'enabled' => env('ACADEMIC_SEARCH_ENABLED', true),
        'api_key' => env('OPENALEX_API_KEY'),
        'base_url' => env('OPENALEX_BASE_URL', 'https://api.openalex.org'),
        'timeout' => (int) env('OPENALEX_TIMEOUT', 8),
        // OpenAlex semantic search supports at most 50 works per request.
        'max_results' => min(50, (int) env('OPENALEX_MAX_RESULTS', 50)),
        'cache_hours' => (int) env('ACADEMIC_SEARCH_CACHE_HOURS', 24),
    ],

    'pitch' => [
        'ffmpeg' => env('FFMPEG_BINARY'),
        'transcription_enabled' => env('PITCH_TRANSCRIPTION_ENABLED', true),
        'model' => env('PITCH_MODEL', 'openai/whisper-tiny'),
        'timeout' => env('PITCH_TIMEOUT', 600),
        'max_duration_seconds' => 180,
    ],

];
