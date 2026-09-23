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
        'reranker' => env('SIMILARITY_RERANKER', 'cross-encoder/ms-marco-MiniLM-L-6-v2'),
        'algorithm_version' => env('SIMILARITY_ALGORITHM_VERSION', 'composite-v2'),
        'semantic_weight' => env('SIMILARITY_SEMANTIC_WEIGHT', 0.50),
        'passage_weight' => env('SIMILARITY_PASSAGE_WEIGHT', 0.30),
        'feature_weight' => env('SIMILARITY_FEATURE_WEIGHT', 0.20),
        'timeout' => env('SIMILARITY_TIMEOUT', 600),
        'request_timeout' => env('SIMILARITY_REQUEST_TIMEOUT', 600),
        'max_upload_kb' => env('SIMILARITY_UPLOAD_MAX_KB', 51200),
    ],

    'assessment' => [
        'enabled' => env('ASSESSMENT_LLM_ENABLED', true),
        'runtime' => env('ASSESSMENT_LLM_RUNTIME', 'llama.cpp'),
        'base_url' => env('ASSESSMENT_LLM_BASE_URL', 'http://127.0.0.1:8081/v1'),
        'model' => env('ASSESSMENT_LLM_MODEL', 'Qwen/Qwen3-1.7B'),
        'gguf_model' => env('ASSESSMENT_LLM_GGUF_MODEL', 'Qwen3-1.7B-Q4_K_M.gguf'),
        'context_tokens' => (int) env('ASSESSMENT_LLM_CONTEXT_TOKENS', 8192),
        'max_output_tokens' => (int) env('ASSESSMENT_LLM_MAX_OUTPUT_TOKENS', 800),
        'temperature' => (float) env('ASSESSMENT_LLM_TEMPERATURE', 0),
        'generation_lock' => env('ASSESSMENT_LLM_GENERATION_LOCK', 'capstonelens-assessment-generation'),
        'timeout' => env('ASSESSMENT_LLM_TIMEOUT', 600),
        'research_reranker_enabled' => env('ASSESSMENT_RESEARCH_RERANKER_ENABLED', true),
        'research_rerank_limit' => (int) env('ASSESSMENT_RESEARCH_RERANK_LIMIT', 50),
        'research_rerank_timeout' => (int) env('ASSESSMENT_RESEARCH_RERANK_TIMEOUT', 120),
    ],

    'openalex' => [
        'enabled' => env('ACADEMIC_SEARCH_ENABLED', true),
        'api_key' => env('OPENALEX_API_KEY'),
        'base_url' => env('OPENALEX_BASE_URL', 'https://api.openalex.org'),
        'timeout' => (int) env('OPENALEX_TIMEOUT', 8),
        'max_results' => (int) env('OPENALEX_MAX_RESULTS', 25),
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
