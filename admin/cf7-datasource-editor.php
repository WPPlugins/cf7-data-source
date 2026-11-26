<?php

if (!defined('ABSPATH')) {
    exit;
}

if ( ! class_exists( 'CF7_DATASOURCE_EDITOR' ) ) {
	class CF7_DATASOURCE_EDITOR {

		private $caller;
		private $ai_provider;
		private $ds_manager;

		/********************** INSTANCE METHODS AND PROPERTIES **********************/
		public function __construct( $ds_manager, $caller ) {
			$this->ds_manager = $ds_manager;
			$this->caller = $caller;

			if ( is_admin() ) {
				add_filter( 'safe_style_css', function( $styles ) {
					$styles[] = 'display';
					return $styles;
				});

				add_filter('kses_allowed_protocols', function ($protocols) {
					$protocols[] = 'data';
					return $protocols;
				});

				add_action(
					'init', function(){
						load_plugin_textdomain( 'cf7-datasource', false, dirname( __FILE__ ) . '/../languages/' );
					}
				);
			}

			// Edit form
			add_action( 'wpcf7_admin_init', array( $this, 'tags_generator' ), 999 );

			if ( is_admin() && current_user_can('manage_options') ) {
				add_action('wp_loaded', function(){
					require_once dirname( __FILE__ ) . '/cf7-datasource-ai-provider.php';
					$this->ai_provider = CF7_DATASOURCE_AI_PROVIDER::get_instance();
				});
			}

			// Informative notice
			add_action( 'admin_notices', array( $this, 'help_notice' ) );
		} // End __construct

		private function admin_resources() {
			global $wpdb;
			if ( function_exists( 'wp_enqueue_code_editor' ) ) {
				wp_enqueue_code_editor( array( 'text/x-sql' ) );
			}
			wp_enqueue_style( 'cf7_datasource_admin_style', plugins_url( '/admin.css', __FILE__ ), array(), CF7_DATASOURCE::$version );
			wp_enqueue_script( 'cf7_datasource_admin_script', plugins_url( '/admin.js', __FILE__ ), array( 'jquery' ), CF7_DATASOURCE::$version );
			add_filter('script_loader_tag', function( $tag, $handle, $src ) {
				if ('cf7_datasource_admin_sql_generator_script' === $handle) {
					$tag = '<script type="module" src="' . esc_url($src) . '"></script>';
				}
				return $tag;
			}, 10, 3);
			wp_enqueue_script( 'cf7_datasource_admin_sql_generator_script', plugins_url( '/sql.generator.js', __FILE__ ), array( 'jquery' ), CF7_DATASOURCE::$version );
			wp_enqueue_script( 'underscore', includes_url( '/js/underscore.min.js' ), array(), false, true );
			wp_enqueue_script( 'backbone', includes_url( '/js/backbone.min.js' ), array( 'jquery' ), false, true );
			wp_enqueue_script( 'wp-shortcode', includes_url( '/js/shortcode.js' ), array( 'backbone', 'underscore' ), false, true );

			wp_localize_script(
				'cf7_datasource_admin_script',
				'cf7_datasource_admin_settings',
				array(
					'mode'         => 'text/x-sql',
					'parserfile'   => plugins_url( '/editor/parsesql.js', __FILE__ ),
					'stylesheet'   => plugins_url( '/editor/sqlcolors.css', __FILE__ ),
					'textWrapping' => false,
					'btnText'	   => esc_attr__( 'Insert & open dialog', 'cf7-datasource' ),
					'btnTitle'	   => esc_attr__( 'Insert the recordset tag and open the field-link dialog', 'cf7-datasource' ),
					'btn2Text'	   => esc_attr__( 'Insert only', 'cf7-datasource' ),
					'btn2Title'	   => esc_attr__( 'Insert the recordset tag', 'cf7-datasource' ),
					'uBtn2Text'	   => esc_attr__( 'Update recordset', 'cf7-datasource' ),
					'uBtn2Title'   => esc_attr__( 'Update recordset tag', 'cf7-datasource' ),
					'uErrorMessage'=> esc_attr__( 'The RecordSet field could not be processed. This may be due to an unsupported data source in your plugin version or manual edits to the RecordSet fields. If neither applies, please report the issue on the plugin\'s website', 'cf7-datasource' ) . '&nbsp;<b><a href="https://cf7-datasource.dwbooster.com/contact-us" target="_blank">https://cf7-datasource.dwbooster.com/contact-us</a></b>',

					// SQL Generator.
					'db_prefix'	   				=> $wpdb->prefix,
					'sql_generator_button_texts'=> [
						'active' => __( 'Generated SQL Query', 'cf7-datasource' ),
						'inactive' => __( 'Generating...', 'cf7-datasource' ),
					],
					'sql_generator_texts' 		=> [
						'in_progress'    		=> __( 'A query generation is already in progress', 'cf7-datasource' ),
						'required_token' 		=> __( 'Hugging Face API token is required', 'cf7-datasource' ),
						'required_description' 	=> __( 'The query description is required', 'cf7-datasource' ),
						'invalid_response' 		=> __( 'Invalid response format from the model', 'cf7-datasource' ),
						'invalid_sql'			=> __( 'Could not extract valid SQL from model response', 'cf7-datasource' ),
						'required_model'		=> __( 'Please select a model', 'cf7-datasource' ),
						'required_api_key'		=> __( 'Please enter a valid API key', 'cf7-datasource' ),
						'settings_saved'		=> __( 'Settings saved successfully', 'cf7-datasource' ),
						'settings_error'		=> __( 'Error saving settings', 'cf7-datasource' ),
						'connection_error'		=> __( 'Connection error. Please check your API key and try again.', 'cf7-datasource' ),
						'select_model'			=> __( 'Select a model...', 'cf7-datasource' ),
						'local_gpu_error'		=> __( 'GPU error: The model ran out of memory. Please try a smaller model or switch to a cloud provider.', 'cf7-datasource' ),
						'local_device_lost'		=> __( 'GPU device lost. Please refresh the page and try again.', 'cf7-datasource' ),
						'local_initialization_failed' => __( 'Failed to initialize the local AI model. Please try again or use a cloud provider.', 'cf7-datasource' ),
					],
					// AI Provider Settings
					'ai_provider'				=> $this->ai_provider->get_current_provider(),
					'ai_model'					=> $this->ai_provider->get_current_model(),
					'ai_providers'				=> $this->ai_provider->get_providers(),
					'ai_api_key'				=> $this->ai_provider->get_api_key(),
					'ai_ajax_nonce'				=> wp_create_nonce( 'cf7-ds-ai-nonce' ),
					'ai_ajax_url'				=> admin_url( 'admin-ajax.php' ),
					'thumb1' => plugins_url( '/images/video-thumb1.png', __FILE__ ),
					'thumb2' => plugins_url( '/images/video-thumb2.png', __FILE__ ),
					'thumb3' => plugins_url( '/images/video-thumb3.png', __FILE__ ),
				)
			);
		} // End js

		public function help_notice() {
			global $pagenow;
			if( ! function_exists( 'get_current_screen' ) ) { return; }
			$screen = get_current_screen();
			if ( 'admin.php' === $pagenow && $screen && 'wpcf7' === $screen->parent_base ) {
				echo '
					<div class="notice notice-info is-dismissible"><p>' .
						__( 'The <b>recordset</b> and <b>recordset field link</b> controls allow filling the form fields with data store in external data sources (user information, post data, taxonomies, Advanced Custom Fields (ACF) and Secured Custom Fields, database, CSV file, JSON, Server Side functions). Learn their use with <b><a href="https://cf7-datasource.dwbooster.com/examples" target="_blank">Practical Examples</a></b>.', 'cf7-datasource' ) // phpcs:ignore WordPress.Security.EscapeOutput
					. '</p></div>';
			}
		} // End help_notice

		public function tags_generator() {
			if ( ! $this->caller->user_can() ) {
				return;
			}

			if ( ! class_exists( 'WPCF7_TagGenerator' ) ) {
				return;
			}
			$tag_generator = WPCF7_TagGenerator::get_instance();

			$tag_generator->add(
				'cf7-recordset',
				__( 'recordset', 'cf7-datasource' ),
				array( $this, 'tag_generator_recordset' ),
				array( 'version' => 2 )
			);

			$tag_generator->add(
				'cf7-link-field',
				__( 'recordset field link', 'cf7-datasource' ),
				array( $this, 'tag_generator_link' ),
				array( 'version' => 2 )
			);
		} // End tags_generator

		public function tag_generator_recordset( $contact_form, $args = '' ) {
			$this->admin_resources();
			$args = wp_parse_args( $args, array() );
			$type = $args['id'];
			?>
			<div class="control-box cf7-datasource-recordset">
				<div style="display:none;"><button id="cf7-ds-video-tutorial" type="button"><?php esc_html_e( 'Video Tutorial', 'cf7-datasource' ); ?></button></div>
				<fieldset>
					<legend><img title="<?php esc_attr_e('Video Tutorial', 'cf7-datasource'); ?>" id="cf7-ds-video-tutorial" src="data:image/svg+xml;base64,PD94bWwgdmVyc2lvbj0iMS4wIiBlbmNvZGluZz0iaXNvLTg4NTktMSI/Pgo8IURPQ1RZUEUgc3ZnIFBVQkxJQyAiLS8vVzNDLy9EVEQgU1ZHIDEuMS8vRU4iICJodHRwOi8vd3d3LnczLm9yZy9HcmFwaGljcy9TVkcvMS4xL0RURC9zdmcxMS5kdGQiPgo8c3ZnIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyIgeG1sbnM6eGxpbms9Imh0dHA6Ly93d3cudzMub3JnLzE5OTkveGxpbmsiIHZlcnNpb249IjEuMSIgaWQ9IkxheWVyXzEiICB3aWR0aD0iNTEyIiBoZWlnaHQ9IjUxMiIgdmlld0JveD0iMCAwIDEyOCAxMjgiIHhtbDpzcGFjZT0icHJlc2VydmUiPgo8Zz4KCTxjaXJjbGUgc3R5bGU9ImZpbGw6I0UxNkI1QTsiIGN4PSI2NCIgY3k9IjY0IiByPSI2NCIvPgoJPHBhdGggc3R5bGU9ImZpbGw6I0QxNjM1NDsiIGQ9Ik0xMTUuMDYxLDEwMi41NzhMOTkuNjA1LDY0LjI1M2MtMC4wMjgtMC4xNTktMC4wOC0wLjMxNC0wLjE1OC0wLjQ2OCAgIGMtMC4wNzMtMC41MjItMC4zOTYtMS4wMzItMS4wMDQtMS40MjlMNDUuNDYyLDI3LjY0NGMtMS4zOC0wLjkwNC0yLjUwOS0wLjI5NC0yLjUwOSwxLjM1NnYwLjUxMnYwLjUxMlY5OXYwLjUxMlYxMDBsMTAuNzk2LDI3LjE3MiAgIEM1Ny4wODgsMTI3LjcxLDYwLjUxLDEyOCw2NCwxMjhDODQuODU1LDEyOCwxMDMuMzc2LDExOC4wMiwxMTUuMDYxLDEwMi41Nzh6Ii8+Cgk8cGF0aCBzdHlsZT0iZmlsbDojRjVGNUY1OyIgZD0iTTQyLjk1MywyOWMwLTEuNjUsMS4xMjktMi4yNiwyLjUwOS0xLjM1Nmw1Mi45ODEsMzQuNzEyYzEuMzgsMC45MDQsMS4zOCwyLjM4NCwwLDMuMjg5ICAgbC01Mi45ODEsMzQuNzExYy0xLjM4LDAuOTA0LTIuNTA5LDAuMjk1LTIuNTA5LTEuMzU1VjI5eiIvPgo8L2c+Cjwvc3ZnPg==" width="50px" align="left" style="margin-right:20px;cursor:pointer;"><?php _e( 'Generate a form-tag for a Recordset Field to read data from sources like user data, posts, taxonomies, and databases. <b><i>(Pro version supports ACF, CSV, server-side functions, and JSON files)</i></b>', 'cf7-datasource' ); // phpcs:ignore WordPress.Security.EscapeOutput
					?>
					<br><a href="https://wordpress.org/support/plugin/cf7-data-source/" target="_blank" style="font-weight:bold;">
					<?php esc_html_e( 'Do you have a question?', 'cf7-datasource' ); ?>
					</a>
					</legend>
					<input type="hidden" data-tag-part="basetype" value="cf7-recordset">
					<?php
					if ( current_user_can( 'manage_options' ) ) :
						?>
					<div style="margin:4px 0;padding:5px 10px; background-color:#fef8ee;border:1px solid #f0b849;border-left: 3px solid #f0b849;line-height:1.8;">
						<?php
						_e( 'Upgrade to the <a href="https://cf7-datasource.dwbooster.com/download" target="_blank"><b>Professional version of the plugin</b></a> to get access to advanced data sources. <a href="https://cf7-datasource.dwbooster.com/download" target="_blank"><b>CLICK HERE</b></a>.', 'cf7-datasource' ); // phpcs:ignore WordPress.Security.EscapeOutput
						?>&nbsp;
						<?php
						_e( 'To try the premium data sources, visit the links: <a href="https://demos.dwbooster.com/cf7-datasource/wp-login.php" target="_blank">WordPress area</a>, and <a href="https://demos.dwbooster.com/cf7-datasource/" target="_blank">public website</a>', 'cf7-datasource' ); // phpcs:ignore WordPress.Security.EscapeOutput
						?>
					</div>
						<?php
					endif;
					?>
					<table class="form-table">
						<tbody>
							<tr>
								<th scope="row"><?php echo esc_html( __( 'Id', 'cf7-datasource' ) ); ?></th>
								<td>
									<input aria-label="<?php esc_attr_e( 'Field id', 'cf7-datasource' ); ?>" type="text" data-tag-part="name" name="name" id="<?php print esc_attr( $args['content'] . '-id' ); ?>" />
								</td>
							</tr>
							<tr>
								<th scope="row"><?php echo esc_html( __( 'Data source', 'cf7-datasource' ) ); ?></th>
								<td>
									<select name="cf7-datasource" aria-label="<?php esc_attr_e( 'Data source', 'cf7-datasource' ); ?>">
										<?php
											print $this->ds_manager->admin_ds_options(); // phpcs:ignore WordPress.Security.EscapeOutput
										?>
										<optgroup label="<?php esc_attr_e( 'Professional version', 'cf7-datasource' ); ?>">
											<option value="professional">* <?php esc_html_e( 'Google Sheets, Excel (or any other CSV file)', 'cf7-datasource' ); ?></option>
											<option value="professional">* <?php esc_html_e( 'Advanced Custom Fields (ACF) - Secured Custom Fields', 'cf7-datasource' ); ?></option>
											<option value="professional">* <?php esc_html_e( 'Server Side functions', 'cf7-datasource' ); ?></option>
											<option value="professional">* <?php esc_html_e( 'Load JSON file', 'cf7-datasource' ); ?></option>
										</optgroup>
									</select>
								</td>
							</tr>
							<?php
								print $this->ds_manager->admin_ds_settings(); // phpcs:ignore WordPress.Security.EscapeOutput
							?>
							<!-- Common -->
							<tr class="cf7-datasource">
								<th scope="row"><?php esc_html_e( 'Callback', 'cf7-datasource' ); ?></th>
								<td>
									<input aria-label="<?php esc_attr_e( 'Callback', 'cf7-datasource' ); ?>" type="text" name="cf7-callback" /><br />
									<i><?php
										esc_html_e( 'Name of javascript function to call after receiving the data source data. The resulting records are assigned to the Recordset.' );
									?></i>
								</td>
							</tr>
							<tr class="cf7-datasource">
								<th scope="row"><?php esc_html_e( 'Debugging', 'cf7-datasource' ); ?></th>
								<td>
									<label><input aria-label="<?php esc_attr_e( 'Debugging', 'cf7-datasource' ); ?>" type="checkbox" name="cf7-debugging" />
									<i><?php
										esc_html_e( 'If the checkbox is ticked the plugin registers the errors in the error_logs file', 'cf7-datasource' );

										$error_logs_path = ini_get( 'error_log' );
									if (
											! empty( $error_logs_path ) &&
											current_user_can( 'manage_options' )
										) {
										print ': '.esc_html( $error_logs_path );
									}
									?></i></label><br /><br />
									<label><?php esc_html_e( 'I want to receive the error logs via email', 'cf7-datasource' ); ?></label>
									<input aria-label="<?php esc_attr_e( 'debugging email', 'cf7-datasource' ); ?>" type="email" name="cf7-debugging-email" value="" />
								</td>
							</tr>
						</tbody>
					</table>
				</fieldset>
			</div>
			<?php
			$ai_providers = $this->ai_provider->get_providers();
			$ai_current_provider = $this->ai_provider->get_current_provider();

			$provider_options = '';
			foreach( $ai_providers as $provider_key => $provider ) {
				$selected = $provider_key === $ai_current_provider ? 'SELECTED' : '';
				$provider_options .= '<option value="' . esc_attr($provider_key) . '" ' . $selected . '>' .esc_html($provider['name']) . '</option>';
			}

			print '
			<div class="cf7-ds-sql-generator-modal" style="display:none;">
				<div class="cf7-ds-sql-generator" style="display:flex;flex-direction:column;height:98vh;">
					<div style="display:flex;align-items:start;margin-bottom:5px;gap:5px;"><span style="font-weight:bold;font-size:18px;flex-grow:1;">(' . esc_html__( 'Experimental', 'cf7-datasource' ) . ')</span><button type="button" id="cf7-ds-close-generator-dialog" class="button-secondary">' . esc_html__( 'Close', 'cf7-datasource' ) . '</button></div>
					<!-- AI Provider Settings -->
					<fieldset style="border:1px solid #ccc;padding:10px;margin-bottom:10px;">
						<legend>' . esc_html__( 'AI Provider Settings', 'cf7-datasource' ) . '</legend>
						<div style="display:flex;gap:5px;flex-wrap:nowrap;align-items:end;">
							<div style="flex-grow:1;">
								<label for="cf7-ds-ai-provider" style="display:block;">' . esc_html__( 'Provider', 'cf7-datasource' ) . '</label>
								<select id="cf7-ds-ai-provider" aria-label="' . esc_attr__( 'AI Provider', 'cf7-datasource' ) . '" style="width:100%;max-width:100%;">
								    ' . $provider_options . '
								</select>
							</div>
							<div id="cf7-ds-ai-model-column" style="vertical-align:top;' . ( in_array($this->ai_provider->get_current_provider(), ['local', 'wordpress-ai']) ? 'display:none;' : '' ) . '">
								<label for="cf7-ds-ai-model" style="display:block;">' . esc_html__( 'Model', 'cf7-datasource' ) . '</label>
								<select id="cf7-ds-ai-model" aria-label="' . esc_attr__( 'AI Model', 'cf7-datasource' ) . '" style="width:100%;max-width:100%;">
										<option value="">' . esc_html__( 'Select a model...', 'cf7-datasource' ) . '</option>
										';
										$current_models = $this->ai_provider->get_models( $this->ai_provider->get_current_provider() );
										if ( ! empty( $current_models ) ) {
											foreach ( $current_models as $model_id => $model_name ) {
												print '<option value="' . esc_attr( $model_id ) . '"' . ( $model_id === $this->ai_provider->get_current_model() ? ' selected' : '' ) . '>' . esc_html( $model_name ) . '</option>';
											}
										}
								print '
								</select>
							</div>
							<div id="cf7-ds-ai-api-key-column" style="vertical-align:top;' . ( in_array($this->ai_provider->get_current_provider(), ['local', 'wordpress-ai']) ? 'display:none;' : '' ) . '">
								<label for="cf7-ds-ai-api-key" style="display:block;">' . esc_html__( 'API Key', 'cf7-datasource' ) . '</label>
								<input type="password" id="cf7-ds-ai-api-key" aria-label="' . esc_attr__( 'API Key', 'cf7-datasource' ) . '" value="' . esc_attr( $this->ai_provider->get_api_key() ) . '" style="width:100%;max-width:100%;" />
							</div>
							<button type="button" id="cf7-ds-ai-save-settings" class="button-secondary">' . esc_html__( 'Save Settings', 'cf7-datasource' ) . '</button>
						</div>
						<div id="cf7-ds-ai-settings-message"></div>
						<div id="cf7-ds-ai-provider-description" style="font-style:italic;margin-top:10px;">' . ( ! empty( $ai_providers[ $ai_current_provider ] ) ? $ai_providers[ $ai_current_provider ]['description'] : '' ) . '</div>
					</fieldset>
					<fieldset style="flex-grow:1;position:relative;border:1px solid #ccc;padding:10px;">
						<legend>' . esc_html__( 'AI SQL Generator', 'cf7-datasource' ) . '</legend>
						<div style="padding-right:20px;overflow:auto;position:absolute;top:10px;right:5px;bottom:10px;left:10px;">
							<div id="cf7-ds-local-inference-section">
								<div style="display:flex;gap:10px;flex-direction:column;">
									<span>' . esc_html__('Please wait while the AI downloads. This may take a moment depending on your network speed.', 'cf7-datasource' ) . '</span>
									<div class="cf7-ds-ai-progress-container" style="width:100%;height:2px;background-color:#ffffff;overflow:hidden;">
										<div class="cf7-ds-ai-progress-bar" id="cf7-ds-ai-progress-bar" style="height:100%;background:#2271b1;width: 0%;transition:width 0.3s ease;"></div>
									</div>
									<div class="cf7-ds-ai-status" id="cf7-ds-ai-status" style="font-style:italic;color: #666;display:none;font-size:11px;font-weight:bold;"></div>
								</div>
								<div id="cf7-ds-gpu-error" style="display:none;max-height:300px;overflow:auto;">
									<h3>' .  esc_html__( 'WebGPU is not supported in your browser', 'cf7-datasource' ) . '</h3>
									<p>' .  esc_html__( 'WebGPU is a modern graphics API for the web. To use this application, you\'ll need a browser with WebGPU support.', 'cf7-datasource' ) . '</p>

									<h4>' .  esc_html__( 'Recommended browsers with WebGPU support:', 'cf7-datasource' ) . '</h4>
									<ul>
										<li>' .  esc_html__( 'Chrome 113 or later', 'cf7-datasource' ) . '</li>
										<li>' .  esc_html__( 'Edge 113 or later', 'cf7-datasource' ) . '</li>
										<li>' .  esc_html__( 'Firefox 121 or later (with the \'dom.webgpu.enabled\' flag enabled)', 'cf7-datasource' ) . '</li>
										<li>' .  esc_html__( 'Safari 17.4 or later', 'cf7-datasource' ) . '</li>
									</ul>

									<h4>' .  esc_html__( 'How to enable WebGPU:', 'cf7-datasource' ) . '</h4>
									<h5>' .  esc_html__( 'In Chrome/Edge:', 'cf7-datasource' ) . '</h5>
									<ol>
										<li>' .  esc_html__( 'Ensure your browser is updated to version 113 or later', 'cf7-datasource' ) . '</li>
										<li>' .  esc_html__( 'WebGPU should be enabled by default', 'cf7-datasource' ) . '</li>
									</ol>

									<h5>' .  esc_html__( 'In Firefox:', 'cf7-datasource' ) . '</h5>
									<ol>
										<li>' .  esc_html__( 'Ensure you have Firefox 121 or later', 'cf7-datasource' ) . '</li>
										<li>' .  esc_html__( 'Type "about:config" in the URL bar', 'cf7-datasource' ) . '</li>
										<li>' .  esc_html__( 'Search for "dom.webgpu.enabled"', 'cf7-datasource' ) . '</li>
										<li>' .  esc_html__( 'Set it to "true" by clicking the toggle button', 'cf7-datasource' ) . '</li>
										<li>' .  esc_html__( 'Restart the browser', 'cf7-datasource' ) . '</li>
									</ol>

									<h5>' .  esc_html__( 'In Safari:', 'cf7-datasource' ) . '</h5>
									<ol>
										<li>' .  esc_html__( 'Ensure you have Safari 17.4 or later', 'cf7-datasource' ) . '</li>
										<li>' .  esc_html__( 'WebGPU should be enabled by default', 'cf7-datasource' ) . '</li>
									</ol>
								</div>
								<!-- Caches Error -->
								<div id="cf7-ds-caches-error" style="display:none;max-height:300px;overflow:auto;">
									<h3>' .  esc_html__( 'Cache API not available!', 'cf7-datasource' ) . '</h3>
									<p>' .  esc_html__( 'Your browser may be using HTTP instead of HTTPS, or it may not support the Cache API.', 'cf7-datasource' ) . '</p>
									<p>' .  esc_html__( 'For full functionality, please:', 'cf7-datasource' ) . '</p>
									<ul>
										<li>' .  esc_html__( 'Open this website using HTTPS (e.g., https://example.com)', 'cf7-datasource' ) . '</li>
										<li>' .  esc_html__( 'Use a modern browser that supports the Cache API', 'cf7-datasource' ) . '</li>
									</ul>
								</div>
							</div>
							<div class="cf7-ds-sql-generator-area">
								<label for="cf7-ds-generator-query-description" style="margin-top:0px;">' . esc_html__( 'Describe what your SQL query should do', 'cf7-datasource' ) . ':</label>
								<textarea id="cf7-ds-generator-query-description" name="cf7-ds-generator-query-description" style="width:100%;margin-bottom:8px;" rows="4" placeholder="' . esc_attr__( 'Example: Find all published posts with more than 10 comments, sorted by comment count', 'cf7-datasource' ) . '"></textarea>
								<div style="text-align:right;"><button type="button" id="cf7-ds-generate-query" class="button-primary">' . esc_html__( 'Generate SQL Query', 'cf7-datasource' ) . '</button></div>
								<label for="cf7-ds-generated-query" style="margin-top:0px;">' . esc_html__( 'Generated SQL Query', 'cf7-datasource' ) . ':</label>
								<div>
									<pre id="cf7-ds-generated-query"></pre>
								</div>
								<div style="text-align:right;">
									<button type="button" id="cf7-ds-generator-use-query" style="margin-rigth:10px;" class="button-primary">' . esc_html__( 'Use It', 'cf7-datasource' ) . '</button>
									<button type="button" id="cf7-ds-generator-test-query" class="button-secondary">' . esc_html__( 'Test Query', 'cf7-datasource' ) . '</button>
								</div>
							</div>
						</div>
					</fieldset>
				</div>
			</div>';
			?>
			<div class="insert-box" style="display:flex;overflow:hidden;box-sizing:border-box;min-height:40px;">
				<input type="text" data-tag-part="tag" name="<?php echo esc_attr( $type ); ?>" class="tag code" readonly="readonly" onfocus="this.select();" style="margin-right:5px;" />

				<div class="submitbox">
					<input type="button" data-taggen="insert-tag" class="button button-primary insert-tag" value="<?php esc_attr_e( 'Insert Tag', 'contact-form-7' ); ?>" />
				</div>

				<br class="clear" />

			</div>
			<?php
			add_action('admin_footer', function() use ( $args, $type ){
			?>
			<script>
				jQuery(function($){
					$('[name="cf7-datasource"]').trigger('change');
					$(document).on('focus', '[name="<?php echo esc_attr( $type ); ?>"].tag.code', function(){ this.select(); });
				});
			</script>
			<style>
				.tag-generator-panel{max-height:485px;}
				[data-id="cf7-recordset"] .insert-box{box-sizing:border-box;min-height:40px;}
				#cf7-ds-generated-query:empty::before{content:"<?php esc_html_e( 'Your SQL query will appear here...', 'cf7-datasource' ); ?>";}
			</style>
			<?php
			}); // End admin_footer.
		} // End tag_generator_recordset

		public function tag_generator_link( $contact_form, $args = '' ) {
			$this->admin_resources();
			$args = wp_parse_args( $args, array() );
			$type = $args['id'];
			?>
			<div class="control-box cf7-datasource-link">
				<input type="hidden" data-tag-part="basetype" value="cf7-link-field">
				<fieldset>
					<legend><?php esc_html_e( 'Generate a form-tag to link a Recordset field with another field in the form to populate it with data read from a data source, like the users data, posts information, taxonomies, databases, CSV files, Advanced Custom Fields (ACF) - Secured Custom Fields, Server Side functions, and JSON files', 'cf7-datasource' );
					?>
					<br><a href="https://wordpress.org/support/plugin/cf7-data-source/" target="_blank" style="font-weight:bold;">
					<?php esc_html_e( 'Do you have a question?', 'cf7-datasource' ); ?>
					</a>
					</legend>

					<table class="form-table">
						<tbody>
							<tr>
								<th scope="row"><?php esc_html_e( 'Id of recordset field', 'cf7-datasource' ); ?></th>
								<td>
									<input list="cf7-recordset-id" aria-label="<?php esc_attr_e( 'Id of recordset field', 'cf7-datasource' ); ?>" type="text" name="cf7-recordset-id" placeholder="cf7-recordset-#" />
									<datalist id="cf7-recordset-id">
									</datalist>
									<br><i><?php esc_html_e( 'Enter the id of a recordset field in the form', 'cf7-datasource' ); ?></i>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Field name', 'cf7-datasource' ); ?></th>
								<td>
									<input list="cf7-field-name" aria-label="<?php esc_attr_e( 'Field name', 'cf7-datasource' ); ?>" type="text" name="cf7-field-name" />
									<datalist id="cf7-field-name">
									</datalist>
									<br><i><?php esc_html_e( 'Enter the name of the field to populate', 'cf7-datasource' ); ?></i>
									<br><label><input type="checkbox" aria-label="<?php esc_attr_e( 'For drop-down menus, checkboxes, and radio buttons keep existing options', 'cf7-datasource' ); ?>" name="cf7-field-keep-options"> <?php esc_html_e( 'For drop-down menus, checkboxes, and radio buttons keep existing options', 'cf7-datasource' ); ?></label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Property for value', 'cf7-datasource' ); ?></th>
								<td>
									<input aria-label="<?php esc_attr_e( 'Property for value', 'cf7-datasource' ); ?>" type="text" name="cf7-attribute-value" />
									<br><i><?php esc_html_e( 'Ex. post_title for post title, or user_email for the email of the user', 'cf7-datasource' ); ?></i>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Property for text', 'cf7-datasource' ); ?></th>
								<td>
									<input aria-label="<?php esc_attr_e( 'Property for text', 'cf7-datasource' ); ?>" type="text" name="cf7-attribute-text" />
									<br><i><?php esc_html_e( 'Use it with drop-down menu fields, checkbox and radio buttons. Ex. post_title', 'cf7-datasource' ); ?></i>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Property for datalist', 'cf7-datasource' ); ?></th>
								<td>
									<input aria-label="<?php esc_attr_e( 'Property for datalist', 'cf7-datasource' ); ?>" type="text" name="cf7-attribute-datalist" />
									<br><i><?php esc_html_e( 'The datalist suggests values to the user as they type. Ex. post_title', 'cf7-datasource' ); ?></i>
								</td>
							</tr>
							<tr>
								<th scope="row">(<?php esc_html_e( 'Other attributes', 'cf7-datasource' ); ?>)</th>
								<td>
									<input aria-label="<?php esc_attr_e( 'Other attributes', 'cf7-datasource' ); ?>" type="text" name="cf7-attribute-extra" />
									<br><i><?php esc_html_e( "attribute_name={record_property}", 'cf7-datasource' ); ?></i>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Condition for filtering', 'cf7-datasource' ); ?></th>
								<td>
									<input aria-label="<?php esc_attr_e( 'Condition for filtering', 'cf7-datasource' ); ?>" type="text" name="cf7-condition" />
									<br><i><?php esc_html_e( 'Condition for filtering the record to use to populate the field from the recordset field. Ex. record[\'user_email\']==\'{field.user-email}\'', 'cf7-datasource' ); ?></i>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Limit', 'cf7-datasource' ); ?></th>
								<td>
									<input aria-label="<?php esc_attr_e( 'Limit', 'cf7-datasource' ); ?>" type="text" name="cf7-limit" />
									<br><i><?php esc_html_e( 'Number of records. According to the linked field, the default value can be one record or any record.', 'cf7-datasource' ); ?></i>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Callback', 'cf7-datasource' ); ?></th>
								<td>
									<input aria-label="<?php esc_attr_e( 'Callback', 'cf7-datasource' ); ?>" type="text" name="cf7-callback" /><br />
									<i><?php
										esc_html_e( 'Name of javascript function to call before assigning the values to the field. It receives the records that satisfy the conditions, and the returning records would be assigned to the field.' );
									?></i>
								</td>
							</tr>
							<tr>
								<th scope="row"></th>
								<td>
									<div style="width:50%;float:left;"></div>
									<div style="width:50%;float:right;text-align:right;">
										<a href="https://cf7-datasource.dwbooster.com/documentation#link-control" target="_blank" class="button-secondary"><?php esc_html_e( 'Recordset-field link HELP', 'cf7-datasource' ); ?></a>
									</div>
									<div style="clear:both;"></div>
								</td>
							</tr>
						</tbody>
					</table>
				</fieldset>
			</div>

			<div class="insert-box" style="display:flex;overflow:hidden;box-sizing:border-box;min-height:40px;">
				<input type="text"  data-tag-part="tag" name="<?php echo esc_attr( $type ); ?>" class="tag code" readonly="readonly" onfocus="this.select();" style="margin-right:5px;" />

				<div class="submitbox">
					<input type="button" data-taggen="insert-tag" class="button button-primary insert-tag" value="<?php esc_attr_e( 'Insert Tag', 'contact-form-7' ); ?>" />
				</div>

				<br class="clear" />

			</div>
			<?php
			add_action('admin_footer', function() use ( $args, $type ){
				?>
				<script>
				jQuery(document).on( 'focus', '[name="<?php echo esc_attr( $type ); ?>"].tag.code', function(){ this.select(); } );
				</script>
				<?php
			}); // End admin_footer.
		} // End tag_generator_link
	} // End class CF7_DATASOURCE_EDITOR
}
