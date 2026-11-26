<?php
/**
 * AI Provider Manager for CF7 Data Source
 * Handles AI provider selection, model management, API keys, and cloud inference.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CF7_DATASOURCE_AI_PROVIDER' ) ) {
	class CF7_DATASOURCE_AI_PROVIDER {

		const OPTION_PROVIDER 	= 'cf7-datasource-ai-provider';
		const OPTION_MODEL    	= 'cf7-datasource-ai-model';
		const OPTION_API_KEY  	= 'cf7-datasource-ai-api-key';

		const SYSTEM_CONTEXT 	= 'You are a SQL generator that ONLY outputs valid SQL code with no explanations.';
		const REQUEST_TIMEOUT   = 180;

		private static $instance = null;

		private $providers    = array();
        private $default_provider = 'gemini';
        private $default_model = 'gemini-3.5-flash';


        public static function get_instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		private function __construct() {
			$this->_init_providers();
			add_action( 'wp_ajax_cf7_ds_ai_save_settings', array( $this, 'ajax_save_settings' ) );
			add_action( 'wp_ajax_cf7_ds_ai_inference', array( $this, 'ajax_inference' ) );
			add_action( 'wp_ajax_cf7_ds_ai_get_models', array( $this, 'ajax_get_models' ) );
			add_action( 'wp_ajax_cf7_ds_ai_get_db_structure', array( $this, 'ajax_get_db_structure' ) );
		}

		private function _init_providers() {
			$desc = sprintf( esc_html__('Get your API Key from %s.', 'cf7-datasource' ), '<a href="%s" target="_blank">%s</a>' );
			$this->providers = array(
				'local' => array(
					'name'        => 'Local (Browser)',
					'description' => esc_html__('Running AI inference in the browser can cause slow performance and high memory usage, especially on low-end devices or with large models. Using cloud-based inference provides faster, more reliable results with access to more powerful and scalable resources.', 'cf7-datasource'),
					'models'      => array(),
				),
				'openai' => array(
					'name'        => 'OpenAI',
					'description' => sprintf($desc, 'https://platform.openai.com/api-keys', 'OpenAI'),
					'models'      => array(
						'gpt-6.2-sol'   => esc_html__('GPT-6.2 Sol (Recommended)', 'cf7-datasource'),
						'gpt-6.2-astra' => esc_html__('GPT-6.2 Astra (Most Capable)', 'cf7-datasource'),
						'gpt-6-astra'   => esc_html__('GPT-6 Astra', 'cf7-datasource'),
						'gpt-6.1-sol'   => esc_html__('GPT-6.1 Sol', 'cf7-datasource'),
						'gpt-6.1-terra' => esc_html__('GPT-6.1 Terra (Fast and Efficient)', 'cf7-datasource'),
						'gpt-6-sol'     => esc_html__('GPT-6 Sol (Coding and Agentic)', 'cf7-datasource'),
						'gpt-6-luna'    => esc_html__('GPT-6 Luna (Efficient)', 'cf7-datasource'),
						'gpt-5.6-sol'   => esc_html__('GPT-5.6 Sol', 'cf7-datasource'),
						'gpt-5.6-terra' => esc_html__('GPT-5.6 Terra (Balanced)', 'cf7-datasource'),
						'gpt-5.6-luna'  => esc_html__('GPT-5.6 Luna (Fast and Cheap)', 'cf7-datasource'),
						'gpt-5.5'       => esc_html__('GPT-5.5', 'cf7-datasource'),
						'gpt-5.4'       => esc_html__('GPT-5.4', 'cf7-datasource'),
						'gpt-5.4-mini'  => esc_html__('GPT-5.4 Mini', 'cf7-datasource'),
					),
				),
				'anthropic' => array(
					'name'        => 'Anthropic (Claude)',
					'description' => sprintf($desc, 'https://console.anthropic.com/settings/keys', 'Anthropic (Claude)'),
					'models'      => array(
						'claude-fable-5-2'          => esc_html__('Claude Fable 5.2 (Most Powerful)', 'cf7-datasource'),
						'claude-opus-5-5'           => esc_html__('Claude Opus 5.5 (Most Capable)', 'cf7-datasource'),
						'claude-sonnet-5-5'         => esc_html__('Claude Sonnet 5.5 (Recommended)', 'cf7-datasource'),
						'claude-haiku-5-5'          => esc_html__('Claude Haiku 5.5 (Fast)', 'cf7-datasource'),
						'claude-fable-5-1'          => esc_html__('Claude Fable 5.1 (Legacy)', 'cf7-datasource'),
						'claude-fable-5'            => esc_html__('Claude Fable 5 (Legacy)', 'cf7-datasource'),
						'claude-opus-5'             => esc_html__('Claude Opus 5 (Legacy)', 'cf7-datasource'),
						'claude-sonnet-5'           => esc_html__('Claude Sonnet 5 (Legacy)', 'cf7-datasource'),
						'claude-opus-4-8'           => esc_html__('Claude Opus 4.8 (Legacy)', 'cf7-datasource'),
						'claude-opus-4-7'           => esc_html__('Claude Opus 4.7 (Legacy)', 'cf7-datasource'),
						'claude-opus-4-6'           => esc_html__('Claude Opus 4.6 (Legacy)', 'cf7-datasource'),
						'claude-sonnet-4-6'         => esc_html__('Claude Sonnet 4.6 (Legacy)', 'cf7-datasource'),
						'claude-opus-4-5-20251101'  => esc_html__('Claude Opus 4.5 (Legacy)', 'cf7-datasource'),
						'claude-haiku-4-5-20251001' => esc_html__('Claude Haiku 4.5 (Legacy)', 'cf7-datasource'),
					),
				),
				'gemini' => array(
					'name'        => 'Google Gemini',
					'description' => sprintf($desc, 'https://aistudio.google.com/app/api-keys', 'Google Gemini'),
					'models'      => array(
						'gemini-4-carbon'       => esc_html__('Gemini 4 Carbon (Most Powerful)', 'cf7-datasource'),
						'gemini-4-neon'         => esc_html__('Gemini 4 Neon', 'cf7-datasource'),
						'gemini-4-argon'        => esc_html__('Gemini 4 Argon (Advanced Reasoning)', 'cf7-datasource'),
						'gemini-4-hydrogen'     => esc_html__('Gemini 4 Hydrogen (Balanced)', 'cf7-datasource'),
						'gemini-3.8-flash'      => esc_html__('Gemini 3.8 Flash (Previous Generation)', 'cf7-datasource'),
						'gemini-3.6-flash'      => esc_html__('Gemini 3.6 Flash (Balanced)', 'cf7-datasource'),
						'gemini-3.5-flash-lite' => esc_html__('Gemini 3.5 Flash-Lite (Ultra Fast)', 'cf7-datasource'),
						'gemini-3.1-flash-lite' => esc_html__('Gemini 3.1 Flash-Lite (Fast & Efficient)', 'cf7-datasource'),
						'gemini-3.1-pro-preview' => esc_html__('Gemini 3.1 Pro (Preview)', 'cf7-datasource'),
					),
				),
				'minimax' => array(
					'name'        => 'MiniMax',
					'description' => sprintf($desc, 'https://platform.minimax.io/user-center/basic-information', 'MiniMax'),
					'models'      => array(
						'MiniMax-M3.1-Flash' => esc_html__('MiniMax M3.1 Flash (Advanced Coding)', 'cf7-datasource'),
						'MiniMax-M3'         => esc_html__('MiniMax M3', 'cf7-datasource'),
					),
				),
				'kimi' => array(
					'name'        => 'Kimi (Moonshot AI)',
					'description' => sprintf($desc, 'https://platform.moonshot.ai/console/api-keys', 'Kimi (Moonshot AI)'),
					'models'      => array(
						'kimi-k3.1-pro'           => esc_html__('Kimi K3.1 Pro (Most Capable)', 'cf7-datasource'),
						'kimi-k3.1-pro-highspeed' => esc_html__('Kimi K3.1 Pro Highspeed', 'cf7-datasource'),
						'kimi-k3'                 => esc_html__('Kimi K3', 'cf7-datasource'),
					),
				),
				'deepseek' => array(
					'name'        => 'DeepSeek',
					'description' => sprintf($desc, 'https://platform.deepseek.com/api_keys', 'DeepSeek'),
					'models'      => array(
						'deepseek-v4-pro' => esc_html__('DeepSeek V4 Pro', 'cf7-datasource'),
						'deepseek-flash'  => esc_html__('DeepSeek V4.1 Flash', 'cf7-datasource'),
					),
				),
			);

            // Check if there are models registered using the WordPress Connector API.
            if (function_exists('wp_ai_client_prompt')) {
                $builder = wp_ai_client_prompt('test');
                if ($builder->is_supported_for_text_generation()) {
                    $this->providers['wordpress-ai'] = array(
                        'name'   => esc_html__('WordPress AI Connector', 'cf7-datasource'),
                        'description' => esc_html__('Use the WordPress AI Connector to generate responses.', 'cf7-datasource'),
                        'models' => array(),
                    );
                    $this->default_provider = 'wordpress-ai';
                    $this->default_model = '';
				}
            }
		}

		public function user_can() {
			return current_user_can( 'manage_options' );
		}

		public function get_providers() {
			return apply_filters( 'cf7_ds_ai_providers', $this->providers );
		}

		public function get_provider_name( $provider ) {
			$providers = $this->get_providers();
			return isset( $providers[ $provider ]['name'] ) ? $providers[ $provider ]['name'] : '';
		}

		public function get_models( $provider ) {
            $providers = $this->get_providers();
            return $providers[$provider]['models'] ?? array();
        }

		public function get_current_provider() {
			return get_option( self::OPTION_PROVIDER, $this->default_provider );
		}

		public function get_current_model() {
			$provider = $this->get_current_provider();
			$model = get_option( self::OPTION_MODEL, $this->default_model );
			return isset($this->providers[ $provider ]['models'][ $model ]) ? $model : array_keys($this->providers[ $provider ]['models'])[0];
		}

		public function get_api_key() {
			$api_key = get_option( self::OPTION_API_KEY, '' );
			return ! empty( $api_key ) ? $api_key : '';
		}

		public function is_local_provider() {
			return 'local' === $this->get_current_provider();
		}

		public function get_wordpress_db_structure( $core_only = false ) {
			global $wpdb;
			$structure = array();

			$tables = $wpdb->get_results( "SHOW TABLES", ARRAY_N );
			if ( ! empty( $tables ) ) {
				foreach ( $tables as $table_row ) {
					$table_name = $table_row[0];

					if ( $core_only ) {
						$prefix = $wpdb->prefix;
						if ( strpos( $table_name, $prefix ) !== 0 ) {
							continue;
						}
						$core_tables = array(
							$prefix . 'posts',
							$prefix . 'postmeta',
							$prefix . 'users',
							$prefix . 'usermeta',
							$prefix . 'comments',
							$prefix . 'commentmeta',
							$prefix . 'terms',
							$prefix . 'term_taxonomy',
							$prefix . 'term_relationships',
							$prefix . 'term_meta',
							$prefix . 'options',
							$prefix . 'links',
							$prefix . 'transients',
							$prefix . 'site',
							$prefix . 'sitemeta',
							$prefix . 'blogs',
							$prefix . 'blog_versions',
							$prefix . 'registration_log',
							$prefix . 'signups',
							$prefix . 'sitecategories',
						);
						if ( ! in_array( $table_name, $core_tables ) ) {
							continue;
						}
					}

					$columns    = $wpdb->get_results( "DESCRIBE `{$table_name}`", ARRAY_A );

					$table_columns = array();
					if ( ! empty( $columns ) ) {
						foreach ( $columns as $column ) {
							$table_columns[] = array(
								'name'    => $column['Field'],
								'type'    => $column['Type'],
								'key'     => $column['Key'],
								'nullable'=> $column['Null'],
								'default' => $column['Default'],
							);
						}
					}

					$structure[ $table_name ] = $table_columns;
				}
			}

			return $structure;
		}

		private function connect_external_database( $connection ) {
			if ( empty( $connection ) || ! is_array( $connection ) ) {
				return new WP_Error( 'invalid_connection', __( 'Invalid database connection parameters', 'cf7-datasource' ) );
			}

			$engine   = isset( $connection['engine'] ) ? sanitize_text_field( wp_unslash( $connection['engine'] ) ) : '';
			$hostname = isset( $connection['hostname'] ) ? sanitize_text_field( wp_unslash( $connection['hostname'] ) ) : '';
			$database = isset( $connection['database'] ) ? sanitize_text_field( wp_unslash( $connection['database'] ) ) : '';
			$username = isset( $connection['username'] ) ? sanitize_text_field( wp_unslash( $connection['username'] ) ) : '';
			$password = isset( $connection['password'] ) ? $connection['password'] : '';

			if ( isset( $connection['dns'] ) ) {
				$engine   = sanitize_text_field( wp_unslash( $connection['dns'] ) );
				$username = isset( $connection['username'] ) ? sanitize_text_field( wp_unslash( $connection['username'] ) ) : '';
				$password = isset( $connection['password'] ) ? $connection['password'] : '';
				$hostname = '';
				$database = '';
			}

			if ( empty( $engine ) ) {
				return new WP_Error( 'missing_engine', __( 'Database engine is required', 'cf7-datasource' ) );
			}

			if ( 'mysql' !== strtolower( $engine ) && 'mysqli' !== strtolower( $engine ) ) {
				return new WP_Error( 'unsupported_engine', __( 'Only MySQL/MySQLi databases are supported for external connections', 'cf7-datasource' ) );
			}

			$link = @mysqli_connect( $hostname, $username, $password, $database );

			if ( ! $link ) {
				$error = mysqli_connect_error();
				return new WP_Error( 'connection_failed', __( 'Could not connect to database', 'cf7-datasource' ) . ': ' . $error );
			}

			$structure = array();
			$result    = mysqli_query( $link, "SHOW TABLES" );

			if ( ! $result ) {
				mysqli_close( $link );
				return new WP_Error( 'query_failed', __( 'Could not retrieve database tables', 'cf7-datasource' ) );
			}

			while ( $table_row = mysqli_fetch_array( $result, MYSQLI_NUM ) ) {
				$table_name = $table_row[0];
				$columns    = mysqli_query( $link, "DESCRIBE `{$table_name}`" );

				$table_columns = array();
				if ( $columns ) {
					while ( $column = mysqli_fetch_array( $columns, MYSQLI_ASSOC ) ) {
						$table_columns[] = array(
							'name'    => $column['Field'],
							'type'    => $column['Type'],
							'key'     => $column['Key'],
							'nullable'=> $column['Null'],
							'default' => $column['Default'],
						);
					}
					mysqli_free_result( $columns );
				}

				$structure[ $table_name ] = $table_columns;
			}

			mysqli_free_result( $result );
			mysqli_close( $link );

			if ( empty( $structure ) ) {
				return new WP_Error( 'no_tables', __( 'No tables found in the external database', 'cf7-datasource' ) );
			}

			return $structure;
		}

		private function build_context_from_structure( $structure ) {
			$context = "WordPress Database Structure:\n\n";

			foreach ( $structure as $table_name => $columns ) {
				$context .= "Table: {$table_name}\n";
				$context .= "Columns:\n";
				foreach ( $columns as $col ) {
					$key_indicator = ! empty( $col['key'] ) ? ' [' . $col['key'] . ']' : '';
					$nullable      = 'NO' === $col['nullable'] ? ' NOT NULL' : '';
					$default       = ! empty( $col['default'] ) ? ' DEFAULT ' . $col['default'] : '';
					$context .= "  - {$col['name']} ({$col['type']}{$key_indicator}{$nullable}{$default})\n";
				}
				$context .= "\n";
			}

			return $context;
		}
        private function itRequiresModelAndApiKey($provider) {
            return 'local' !== $provider && 'wordpress-ai' !== $provider;
        }

		public function save_settings( $provider, $model = '', $api_key = '' ) {
			if ( ! $this->user_can() ) {
				return new WP_Error( 'permission_denied', __( 'Permission denied', 'cf7-datasource' ) );
			}

			if ( empty( $provider ) ) {
				return new WP_Error( 'invalid_provider', __( 'Provider is required', 'cf7-datasource' ) );
			}

			$providers = $this->get_providers();
			if ( ! isset( $providers[ $provider ] ) ) {
				return new WP_Error( 'unknown_provider', __( 'Unknown provider', 'cf7-datasource' ) );
			}

			update_option( self::OPTION_PROVIDER, sanitize_text_field( $provider ) );

			if ( $this->itRequiresModelAndApiKey( $provider ) ) {
				if ( empty( $model ) ) {
					return new WP_Error( 'missing_model', __( 'Model is required for cloud providers', 'cf7-datasource' ) );
				}
				if ( empty( $api_key ) ) {
					return new WP_Error( 'missing_api_key', __( 'API key is required for cloud providers', 'cf7-datasource' ) );
				}

				update_option( self::OPTION_MODEL, sanitize_text_field( $model ) );
				update_option( self::OPTION_API_KEY, sanitize_text_field( $api_key ) );
			} else {
				delete_option( self::OPTION_MODEL );
				delete_option( self::OPTION_API_KEY );
			}

			return true;
		}

		public function ajax_save_settings() {
			check_ajax_referer( 'cf7-ds-ai-nonce', 'nonce' );

			if ( ! $this->user_can() ) {
				wp_send_json_error( array( 'message' => __( 'Permission denied', 'cf7-datasource' ) ), 403 );
			}

			$provider = isset( $_POST['provider'] ) ? sanitize_text_field( wp_unslash( $_POST['provider'] ) ) : '';
			$model    = isset( $_POST['model'] ) ? sanitize_text_field( wp_unslash( $_POST['model'] ) ) : '';
			$api_key  = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';

			if ( $this->itRequiresModelAndApiKey( $provider ) ) {
				if ( empty( $model ) || empty( $api_key ) ) {
					wp_send_json_error( array( 'message' => __( 'Please select a model and enter a valid API key', 'cf7-datasource' ) ), 400 );
				}
			}

			$result = $this->save_settings( $provider, $model, $api_key );

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
			}

			wp_send_json_success( array( 'message' => __( 'Settings saved successfully', 'cf7-datasource' ) ) );
		}

		public function ajax_get_models() {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

			if ( empty( $nonce ) ) {
				wp_send_json_error( array( 'message' => 'Nonce is missing' ), 400 );
			}

			if ( ! wp_verify_nonce( $nonce, 'cf7-ds-ai-nonce' ) ) {
				wp_send_json_error( array( 'message' => 'Invalid nonce: ' . substr( $nonce, 0, 10 ) . '...' ), 400 );
			}

			if ( ! $this->user_can() ) {
				wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
			}

			$provider = isset( $_POST['provider'] ) ? sanitize_text_field( wp_unslash( $_POST['provider'] ) ) : '';

			if ( empty( $provider ) ) {
				wp_send_json_error( array( 'message' => 'Provider is required' ), 400 );
			}

			$providers = $this->get_providers();
			if ( ! isset( $providers[ $provider ] ) ) {
				wp_send_json_error( array( 'message' => 'Invalid provider: ' . $provider ), 400 );
			}

			$models = $this->get_models( $provider );
			wp_send_json_success( array( 'models' => $models ) );
		}

		public function ajax_get_db_structure() {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

			if ( empty( $nonce ) ) {
				wp_send_json_error( array( 'message' => 'Nonce is missing' ), 400 );
			}

			if ( ! wp_verify_nonce( $nonce, 'cf7-ds-ai-nonce' ) ) {
				wp_send_json_error( array( 'message' => 'Invalid nonce' ), 400 );
			}

			if ( ! $this->user_can() ) {
				wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
			}

			$db_connection = isset( $_POST['db_connection'] ) ? wp_unslash( $_POST['db_connection'] ) : array();

			$structure = null;

			if ( ! empty( $db_connection ) && is_array( $db_connection ) ) {
				$connection_result = $this->connect_external_database( $db_connection );
				if ( is_wp_error( $connection_result ) ) {
					wp_send_json_error( array( 'message' => $connection_result->get_error_message() ), 400 );
				}
				$structure = $connection_result;
			}

			if ( empty( $structure ) ) {
				$structure = $this->get_wordpress_db_structure( true );
			}

			$context = $this->build_context_from_structure( $structure );
			wp_send_json_success( array( 'context' => $context ) );
		}

		public function ajax_inference() {
			check_ajax_referer( 'cf7-ds-ai-nonce', 'nonce' );

			if ( ! $this->user_can() ) {
				wp_send_json_error( array( 'message' => __( 'Permission denied', 'cf7-datasource' ) ), 403 );
			}

			$description = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';
			$db_connection = isset( $_POST['db_connection'] ) ? wp_unslash( $_POST['db_connection'] ) : array();

			if ( empty( $description ) ) {
				wp_send_json_error( array( 'message' => __( 'Query description is required', 'cf7-datasource' ) ), 400 );
			}

			$provider = $this->get_current_provider();
			$model    = $this->get_current_model();
			$api_key  = $this->get_api_key();

			if ( 'local' === $provider ) {
				wp_send_json_error( array( 'message' => __( 'Local provider does not use server-side inference', 'cf7-datasource' ) ), 400 );
			}

			if ( $this->itRequiresModelAndApiKey( $provider ) && empty( $api_key ) ) {
				wp_send_json_error( array( 'message' => __( 'API key not configured', 'cf7-datasource' ) ), 400 );
			}

			$structure = null;

			if ( ! empty( $db_connection ) && is_array( $db_connection ) ) {
				$connection_result = $this->connect_external_database( $db_connection );
				if ( is_wp_error( $connection_result ) ) {
					wp_send_json_error( array( 'message' => $connection_result->get_error_message() ), 400 );
				}
				$structure = $connection_result;
			}

			if ( empty( $structure ) ) {
				$structure = $this->get_wordpress_db_structure( true );
			}

			$context    = $this->build_context_from_structure( $structure );

			$prompt  = self::SYSTEM_CONTEXT . "\n\n";
			$prompt .= $context;
			$prompt .= "\nTask: Generate a SELECT query that does the following:\n";
			$prompt .= $description . "\n\n";
			$prompt .= "IMPORTANT: Your entire response must be ONLY the SQL query with no explanations, comments, or other text.";

			$result = $this->call_ai_api( $provider, $model, $api_key, $prompt );

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ), 500 );
			}

			wp_send_json_success( array( 'sql' => $result ) );
		}

		private function call_ai_api( $provider, $model, $api_key, $prompt ) {
			$provider = strtolower($provider);
			switch ( $provider ) {
                case 'wordpress-ai':
                    return $this->call_wordpress_ai_connector( $prompt );
				case 'openai':
					return $this->call_openai( $model, $api_key, $prompt );
				case 'anthropic':
					return $this->call_anthropic( $model, $api_key, $prompt );
				case 'gemini':
					return $this->call_gemini( $model, $api_key, $prompt );
				case 'minimax':
					return $this->call_minimax( $model, $api_key, $prompt );
				case 'kimi':
					return $this->call_kimi( $model, $api_key, $prompt );
				case 'deepseek':
					return $this->call_deepseek( $model, $api_key, $prompt );
				default:
					return new WP_Error( 'unknown_provider', __( 'Unknown AI provider', 'cf7-datasource' ) );
			}
		}

        private function call_wordpress_ai_connector( $prompt ) {
            $_set_timeout = function ($timeout) {
                return self::REQUEST_TIMEOUT;
            };
            add_filter('wp_ai_client_default_request_timeout', $_set_timeout, 999);

            try {
                $response = wp_ai_client_prompt($prompt)
                    ->using_system_instruction(self::SYSTEM_CONTEXT)
                    ->generate_text();
            } finally {
                remove_filter('wp_ai_client_default_request_timeout', $_set_timeout, 999);
            }
            return $response;
        }

		private function call_openai( $model, $api_key, $prompt ) {
			$response = wp_remote_post(
				'https://api.openai.com/v1/chat/completions',
				array(
					'headers' => array(
						'Authorization' => 'Bearer ' . $api_key,
						'Content-Type'  => 'application/json',
					),
					'body'    => wp_json_encode(
						array(
							'model'       => $model,
							'messages'    => array(
								array(
									'role'    => 'system',
									'content' => self::SYSTEM_CONTEXT,
								),
								array(
									'role'    => 'user',
									'content' => $prompt,
								),
							),
						)
					),
					'timeout' => self::REQUEST_TIMEOUT,
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( isset( $body['error'] ) ) {
				return new WP_Error( 'api_error', $body['error']['message'] );
			}

			if ( isset( $body['choices'][0]['message']['content'] ) ) {
				return $body['choices'][0]['message']['content'];
			}

			return new WP_Error( 'invalid_response', __( 'Invalid response from OpenAI', 'cf7-datasource' ) );
		}

		private function call_anthropic( $model, $api_key, $prompt ) {
			$response = wp_remote_post(
				'https://api.anthropic.com/v1/messages',
				array(
					'headers' => array(
						'x-api-key'       => $api_key,
						'anthropic-version'=> '2025-01-01',
						'Content-Type'    => 'application/json',
					),
					'body'    => wp_json_encode(
						array(
							'model'      => $model,
							'max_tokens' => 8000,
							'messages'   => array(
								array(
									'role'    => 'system',
									'content' => self::SYSTEM_CONTEXT,
								),
								array(
									'role'    => 'user',
									'content' => $prompt,
								),
							),
						)
					),
					'timeout' => self::REQUEST_TIMEOUT,
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( isset( $body['error'] ) ) {
				return new WP_Error( 'api_error', $body['error']['message'] );
			}

			if ( isset( $body['content'][0]['text'] ) ) {
				return $body['content'][0]['text'];
			}

			return new WP_Error( 'invalid_response', __( 'Invalid response from Anthropic', 'cf7-datasource' ) );
		}

		private function call_gemini( $model, $api_key, $prompt ) {
			$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . $api_key;

			$response = wp_remote_post(
				$url,
				array(
					'headers' => array(
						'Content-Type' => 'application/json',
					),
					'body'    => wp_json_encode(
						array(
							'contents' => array(
								array(
									'parts' => array(
										array(
											'text' => $prompt,
										),
									),
								),
							),
						)
					),
					'timeout' => self::REQUEST_TIMEOUT,
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( isset( $body['error'] ) ) {
				return new WP_Error( 'api_error', $body['error']['message'] );
			}

			if ( isset( $body['candidates'][0]['content']['parts'][0]['text'] ) ) {
				return $body['candidates'][0]['content']['parts'][0]['text'];
			}

			return new WP_Error( 'invalid_response', __( 'Invalid response from Gemini', 'cf7-datasource' ) );
		}

		/**
         * Call MiniMax API with automatic continuation handling
         */
        private function call_minimax($model, $api_key, $prompt) {
            $url = 'https://api.minimax.io/v1/chat/completions';

            $messages = array(
                array(
                    'role' => 'system',
                    'content' => self::SYSTEM_CONTEXT
                ),
                array(
                    'role' => 'user',
                    'content' => $prompt
                )
            );

            $data = array(
                'model' => $model,
                'messages' => $messages
            );

            $response = wp_remote_post($url, array(
                'headers' => array(
                    'Content-Type'  => 'application/json',
                    'Authorization' => 'Bearer ' . $api_key
                ),
                'body' 		=> json_encode($data),
				'timeout' 	=> self::REQUEST_TIMEOUT
            ));

            if (is_wp_error($response)) {
                return $response;
            }

            $body = json_decode(wp_remote_retrieve_body($response), true);

            if (isset($body['choices'][0]['message']['content'])) {
                return $body['choices'][0]['message']['content'];
            }

			return new WP_Error( 'invalid_response', __( 'Invalid response from MiniMax', 'cf7-datasource' ) );
        }

		/**
         * Call Kimi (Moonshot AI) API with automatic continuation handling
         */
        private function call_kimi($model, $api_key, $prompt) {
            $url = 'https://api.moonshot.ai/v1/chat/completions';

            $messages = array(
                array(
                    'role' => 'system',
                    'content' => self::SYSTEM_CONTEXT
                ),
                array(
                    'role' => 'user',
                    'content' => $prompt
                )
            );

            $data = array(
                'model' => $model,
                'messages' => $messages
            );

            $response = wp_remote_post($url, array(
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer ' . $api_key
                ),
                'body' => json_encode($data),
                'timeout' => self::REQUEST_TIMEOUT
            ));

            if (is_wp_error($response)) {
                return $response;
            }

            $body = json_decode(wp_remote_retrieve_body($response), true);

            if (isset($body['choices'][0]['message']['content'])) {
                return $body['choices'][0]['message']['content'];
            }

            return new WP_Error( 'invalid_response', __( 'Invalid response from Kimi', 'cf7-datasource' ) );
        }

        /**
         * Call DeepSeek API with automatic continuation handling
         */
        private function call_deepseek($model, $api_key, $prompt) {
            $url = 'https://api.deepseek.com/v1/chat/completions';

            $messages = array(
                array(
                    'role'    => 'system',
                    'content' => self::SYSTEM_CONTEXT
                ),
                array(
                    'role'    => 'user',
                    'content' => $prompt
                )
            );

            $data = array(
                'model'      => $model,
                'messages'   => $messages
            );

            $response = wp_remote_post($url, array(
                'headers' => array(
                    'Content-Type'  => 'application/json',
                    'Authorization' => 'Bearer ' . $api_key
                ),
                'body'    => json_encode($data),
                'timeout' => self::REQUEST_TIMEOUT
            ));

            if (is_wp_error($response)) {
                return $response;
            }

            $body = json_decode(wp_remote_retrieve_body($response), true);

            if (isset($body['choices'][0]['message']['content'])) {
                return $body['choices'][0]['message']['content'];
            }

            return new WP_Error( 'invalid_response', __( 'Invalid response from DeepSeek', 'cf7-datasource' ) );
        }
	}

	CF7_DATASOURCE_AI_PROVIDER::get_instance();
}