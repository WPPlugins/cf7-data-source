import * as webllm from "https://esm.run/@mlc-ai/web-llm";

window.wpcf7_ds_ai_loaded_model = false;

const messages = [{
		content: `You are a SQL generator that ONLY outputs valid SQL code with no explanations.`,
		role: "system",
	},
];

class CF7DSSQLQueryGenerator {
	#model      = 'Qwen2.5-Coder-3B-Instruct-q4f16_1-MLC';
	// #model      = 'Qwen2.5-Coder-1.5B-Instruct-q4f16_1-MLC';
	#texts 		= {
		'in_progress'    		: 'A query generation is already in progress',
		'required_description' 	: 'The query description is required',
		'invalid_response' 		: 'Invalid response format from the model',
		'invalid_sql'			: 'Could not extract valid SQL from model response',
		'required_model'		: 'Please select a model',
		'required_api_key'		: 'Please enter a valid API key',
		'settings_saved'		: 'Settings saved successfully',
		'settings_error'		: 'Error saving settings',
		'connection_error'		: 'Connection error. Please check your API key and try again.',
		'please_wait'			: 'Please wait while the AI downloads. This may take a moment depending on your network speed.',
		'local_gpu_error'		: 'GPU error: The model ran out of memory. Please try closing other browser tabs or switch to a cloud provider.',
		'local_device_lost'		: 'GPU device lost. Please refresh the page and try again.',
		'local_initialization_failed': 'Failed to initialize the local AI model. Please try again or use a cloud provider.',
	};
	#isProcessing 	= false;
	#tablePrefix 	= 'wp_';
	#engine			= null;
	#currentProvider = 'local';
	#currentModel = '';
	#currentApiKey = '';
	#providers = {};
	#ajaxUrl = '';
	#ajaxNonce = '';

    constructor(tablePrefix = '', texts = {}, aiSettings = {}) {
		this.#tablePrefix 	= tablePrefix || 'wp_';
		this.setTexts(texts);

		if (aiSettings) {
			this.#currentProvider = aiSettings.provider || 'local';
			this.#currentModel = aiSettings.model || '';
			this.#currentApiKey = aiSettings.apiKey || '';
			this.#providers = aiSettings.providers || {};
			this.#ajaxUrl = aiSettings.ajaxUrl || '';
			this.#ajaxNonce = aiSettings.ajaxNonce || '';
		}
	}

	async initializeWebLLMEngine() {
		if (this.#engine == null) {
			this.#engine = new webllm.MLCEngine();
			this.#engine.setInitProgressCallback(function( report ){
				console.log("initialize", report.progress);
				const statusEl = document.getElementById('cf7-ds-ai-status');
				if (statusEl) {
					statusEl.textContent = report.text;
				}
				const progressBar = document.getElementById('cf7-ds-ai-progress-bar');
				if (progressBar && report.progress !== undefined) {
					progressBar.style.width = `${report.progress * 100}%`;
				}
			});
		}
		const statusEl = document.getElementById('cf7-ds-ai-status');
		if (statusEl) {
			statusEl.style.display = 'block';
		}

		let config = {
			temperature: 0.0,
			top_p: 1,
			context_window_size: -1,
			sliding_window_size: 2048,
			attention_sink_size: 1024,
		};

		if ( typeof navigator == 'undefined' || ! navigator.gpu ) {
			const area = document.getElementsByClassName('cf7-ds-sql-generator-area')[0];
			if (area) area.style.display = 'none';
			const gpuError = document.getElementById('cf7-ds-gpu-error');
			if (gpuError) gpuError.style.display = 'block';
			throw new Error(this.#texts.local_initialization_failed);
		}

		if ( typeof window == 'undefined' || ! window.caches ) {
			const area = document.getElementsByClassName('cf7-ds-sql-generator-area')[0];
			if (area) area.style.display = 'none';
			const cachesError = document.getElementById('cf7-ds-caches-error');
			if (cachesError) cachesError.style.display = 'block';
			throw new Error(this.#texts.local_initialization_failed);
		}

		try {
			await this.#engine.reload(this.#model, config);
			await this.#engine.resetChat();
			window.wpcf7_ds_ai_loaded_model = true;
		} catch (error) {
			console.error('WebLLM initialization error:', error);
			if (error.message && (error.message.includes('Out of memory') || error.message.includes('Device was lost') || error.message.includes('GPUDeviceLostInfo'))) {
				throw new Error(this.#texts.local_gpu_error);
			}
			throw new Error(this.#texts.local_initialization_failed);
		}
	}

    setTexts(texts = {}) {
        this.#texts = Object.assign(this.#texts, texts);
    }

	getTexts() {
		return this.#texts;
	}

	getIsProcessing() {
		return this.#isProcessing;
	}

	getProvider() {
		return this.#currentProvider;
	}

	getModel() {
		return this.#currentModel;
	}

	getApiKey() {
		return this.#currentApiKey;
	}

	setProvider(provider) {
		this.#currentProvider = provider;
	}

	setModel(model) {
		this.#currentModel = model;
	}

	setApiKey(apiKey) {
		this.#currentApiKey = apiKey;
	}

	getModels() {
		if (this.#providers[this.#currentProvider]) {
			return this.#providers[this.#currentProvider].models || {};
		}
		return {};
	}

	async updateModelsForProvider(provider) {
		this.#currentProvider = provider;
        switch (provider) {
            case 'local':
                this.hideCloudFields();
                this.showLocalFields();
                break;
            case 'wordpress-ai':
                this.hideCloudFields();
                this.hideLocalFields();
                break;
            default:
                this.showCloudFields();
                this.hideLocalFields();
        }
	}

	showCloudFields() {
		document.getElementById('cf7-ds-ai-model-column').style.display="";
		document.getElementById('cf7-ds-ai-api-key-column').style.display="";
		const localSection = document.getElementById('cf7-ds-local-inference-section');

		if (localSection) localSection.style.display = 'none';
	}

	hideCloudFields() {
		document.getElementById('cf7-ds-ai-model-column').style.display="none";
		document.getElementById('cf7-ds-ai-api-key-column').style.display="none";
		const localSection = document.getElementById('cf7-ds-local-inference-section');

		if (localSection) localSection.style.display = '';
	}

	showLocalFields() {
		const localSection = document.getElementById('cf7-ds-local-inference-section');
		const area = document.getElementsByClassName('cf7-ds-sql-generator-area')[0];

		if (localSection) localSection.style.display = '';
		if (area) {
			area.classList.add('cf7-ds-sql-generator-area-disabled');
		}

		if (!window.wpcf7_ds_ai_loaded_model) {
			this.initializeWebLLMEngine()
				.then(() => {
					if (area) area.classList.remove('cf7-ds-sql-generator-area-disabled');
				})
				.catch((err) => {
					console.error('Failed to initialize local AI:', err);
					alert(err.message || this.#texts.local_initialization_failed);
					this.initializeWebLLMEngine()
						.then(() => {
							if (area) area.classList.remove('cf7-ds-sql-generator-area-disabled');
						})
						.catch((err2) => {
							console.error('Retry also failed:', err2);
							alert(err2.message || this.#texts.local_gpu_error);
						});
				});
		} else {
			if (area) area.classList.remove('cf7-ds-sql-generator-area-disabled');
		}
	}

	hideLocalFields() {
		const localSection = document.getElementById('cf7-ds-local-inference-section');
		const area = document.getElementsByClassName('cf7-ds-sql-generator-area')[0];

		if (localSection) localSection.style.display = 'none';
		if (area) area.classList.remove('cf7-ds-sql-generator-area-disabled');
	}

	formatSqlOutput(generatedText) {
		const selectPattern = /SELECT[\s\S]*?;/i;
		const selectMatch = generatedText.match(selectPattern);

		if (selectMatch) {
			return selectMatch[0].trim();
		}

		const sqlPattern = /[A-Z][\w\s().,*=<>'"]+(FROM|JOIN)[\w\s().,*=<>'"]+;/i;
		const sqlMatch = generatedText.match(sqlPattern);

		if (sqlMatch) {
			return sqlMatch[0].trim();
		}

		let cleanedText = generatedText.replace(/```sql\n*/gi, "").replace(/\n*```/gi, "").trim();

		if (/^SELECT/i.test(cleanedText)) {
			return cleanedText.endsWith(";") ? cleanedText : `${cleanedText};`;
		}
		return cleanedText;
	}

	escapeHTML(str) {
		return str
			.replace(/&/g, "&amp;")
			.replace(/</g, "&lt;")
			.replace(/>/g, "&gt;");
	}

	async saveSettings(provider, model, apiKey) {
		return new Promise((resolve, reject) => {
			jQuery.ajax({
				url: this.#ajaxUrl,
				method: 'POST',
				dataType: 'json',
				data: {
					action: 'cf7_ds_ai_save_settings',
					nonce: this.#ajaxNonce,
					provider: provider,
					model: model,
					api_key: apiKey
				},
				success: (response) => {
					if (response.success) {
						this.#currentProvider = provider;
						this.#currentModel = model;
						this.#currentApiKey = apiKey;
						resolve(response);
					} else {
						reject(new Error(response.data.message));
					}
				},
				error: (xhr, status, error) => {
					reject(new Error(error || this.#texts.settings_error));
				}
			});
		});
	}

	async getModelsForProvider(provider) {
		return new Promise((resolve, reject) => {
			const ajaxData = {
				action: 'cf7_ds_ai_get_models',
				nonce: this.#ajaxNonce,
				provider: provider
			};
			console.log('getModelsForProvider sending:', ajaxData);
			jQuery.ajax({
				url: this.#ajaxUrl,
				method: 'POST',
				dataType: 'json',
				data: ajaxData,
				success: (response) => {
					console.log('getModelsForProvider response:', response);
					if (response.success) {
						resolve(response.data.models);
					} else {
						reject(new Error(response.data && response.data.message || 'Failed to load models'));
					}
				},
				error: (xhr, status, error) => {
					console.log('getModelsForProvider error:', xhr.status, xhr.responseText);
					let msg = 'Failed to load models';
					if (xhr.status === 400 && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
						msg = xhr.responseJSON.data.message;
					} else if (xhr.status === 403) {
						msg = 'Permission denied - please refresh and try again';
					} else if (error) {
						msg = error;
					}
					reject(new Error(msg));
				}
			});
		});
	}

	async generateCloudQuery(description) {
		let $ = jQuery;
		let data = {
			action: 'cf7_ds_ai_inference',
			nonce: this.#ajaxNonce,
			description: description
		};
		let db = $('[name="cf7-database-connection"]:checked');
		if ( db.length ) {
			let db_connection = db.val();
			if ( db_connection != 'website' ) {
				data['db_connection'] = {};
				if ( db_connection == 'components') {
					data['db_connection'] = {
						'engine': $('[name="cf7-database-engine"]').val(),
						'hostname': $('[name="cf7-database-hostname"]').val(),
						'database': $('[name="cf7-database-database"]').val(),
						'username': $('[name="cf7-database-username"]').val(),
						'password': $('[name="cf7-database-password"]').val(),
					};
				}
				if ( db_connection == 'dns') {
					data['db_connection'] = {
						'dns': $('[name="cf7-database-engine"]').val(),
						'username': $('[name="cf7-database-username"]').val(),
						'password': $('[name="cf7-database-password"]').val(),
					};
				}
			}
		}
		return new Promise((resolve, reject) => {
			jQuery.ajax({
				url: this.#ajaxUrl,
				method: 'POST',
				dataType: 'json',
				data: data,
				success: (response) => {
					if (response.success) {
						resolve(response.data.sql);
					} else {
						reject(new Error(response.data && response.data.message || 'Inference failed'));
					}
				},
				error: (xhr, status, error) => {
					let msg = this.#texts.connection_error;
					if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
						msg = xhr.responseJSON.data.message;
					}
					reject(new Error(msg));
				}
			});
		});
	}

	async getDbStructure() {
		let $ = jQuery;
		let data = {
			action: 'cf7_ds_ai_get_db_structure',
			nonce: this.#ajaxNonce
		};
		let db = $('[name="cf7-database-connection"]:checked');
		if ( db.length ) {
			let db_connection = db.val();
			if ( db_connection != 'website' ) {
				data['db_connection'] = {};
				if ( db_connection == 'components') {
					data['db_connection'] = {
						'engine': $('[name="cf7-database-engine"]').val(),
						'hostname': $('[name="cf7-database-hostname"]').val(),
						'database': $('[name="cf7-database-database"]').val(),
						'username': $('[name="cf7-database-username"]').val(),
						'password': $('[name="cf7-database-password"]').val(),
					};
				}
				if ( db_connection == 'dns') {
					data['db_connection'] = {
						'dns': $('[name="cf7-database-engine"]').val(),
						'username': $('[name="cf7-database-username"]').val(),
						'password': $('[name="cf7-database-password"]').val(),
					};
				}
			}
		}
		return new Promise((resolve, reject) => {
			jQuery.ajax({
				url: this.#ajaxUrl,
				method: 'POST',
				dataType: 'json',
				data: data,
				success: (response) => {
					if (response.success) {
						resolve(response.data.context);
					} else {
						reject(new Error(response.data && response.data.message || 'Failed to get database structure'));
					}
				},
				error: (xhr, status, error) => {
					reject(new Error(error || 'Failed to get database structure'));
				}
			});
		});
	}

    async generateQuery(description, container) {
		description = String(description).replace(/^[\n\r]*/, '').replace(/[\n\r]*$/, '').trim();

		if (!description.replace(/[\r\n\s]/g,'').length) {
            throw new Error(this.#texts.required_description);
		}

        if (this.#isProcessing) {
            throw new Error(this.#texts.in_progress);
        }

        this.#isProcessing = true;

        try {
			if (this.#currentProvider === 'local') {
				return await this.generateLocalQuery(description, container);
			} else {
                if ( this.#currentProvider !== 'wordpress-ai' ) {
                    if (!this.#currentModel) {
                        throw new Error(this.#texts.required_model);
                    }
                    if (!this.#currentApiKey) {
                        throw new Error(this.#texts.required_api_key);
                    }
                }
				return await this.generateCloudQuery(description).then(sql => {
                    sql = this.formatSqlOutput(sql);
					container.innerHTML = this.escapeHTML(sql);
					return sql;
				});
			}
        } catch (error) {
            console.error("SQL generation error:", error);
            alert(error.message || 'An error occurred');
            throw error;
        } finally {
            this.#isProcessing = false;
        }
    }

	async generateLocalQuery(description, container) {
		let dbContext = '';
		try {
			dbContext = await this.getDbStructure();
		} catch (err) {
			console.warn('Failed to get DB structure, using fallback:', err);
			dbContext = `WordPress Database Context:
- Table prefix: ${this.#tablePrefix}
- Common tables: ${this.#tablePrefix}posts, ${this.#tablePrefix}postmeta, ${this.#tablePrefix}users, ${this.#tablePrefix}comments, ${this.#tablePrefix}options, ${this.#tablePrefix}terms`;
		}

		try {
			await this.#engine.resetChat();
		} catch (err) {
			console.error('Engine reset failed, reinitializing:', err);
			this.#engine = null;
			window.wpcf7_ds_ai_loaded_model = false;
			await this.initializeWebLLMEngine();
		}

		let curMessage = "";

		messages.splice(1);
		messages.push({
			content: `You are a SQL generator that ONLY outputs valid SQL code with no explanations.

${dbContext}

Task: Generate a SELECT query that does the following:
${description}

IMPORTANT: Your entire response must be ONLY the SQL query with no explanations, comments, or other text.`,
			role: "user",
		});

		try {
			const completion = await this.#engine.chat.completions.create({
				stream: true,
				messages
			});

			for await(const chunk of completion) {
				try {
					const curDelta = chunk.choices[0].delta.content;
					if (curDelta) {
						curMessage += curDelta;
					}
					const formatted = this.formatSqlOutput(curMessage);
					container.innerHTML = this.escapeHTML(formatted);
				} catch (err) {}
			}

			const finalMessage = await this.#engine.getMessage();
			const finalFormatted = this.formatSqlOutput(finalMessage);
			container.innerHTML = this.escapeHTML(finalFormatted);
			return finalFormatted;
		} catch (err) {
			console.error('Local inference error:', err);
			if (err.message && (
				err.message.includes('Out of memory') ||
				err.message.includes('Device was lost') ||
				err.message.includes('GPUDeviceLostInfo') ||
				err.message.includes('Not enough memory') ||
				err.message.includes('Object has been disposed') ||
				err.message.includes('Device lost')
			)) {
				this.#engine = null;
				window.wpcf7_ds_ai_loaded_model = false;
				throw new Error(this.#texts.local_gpu_error);
			}
			throw err;
		}
	}
}

(function(){
	if ( 'jQuery' in window ) {
		let $ = jQuery;
		let generator;
		let query = '';

		function esc(v) {
			return v.replace(/</g, '&#60;')
					.replace(/>/g, '&#62;')
					.replace(/\[/g, '&#91;')
					.replace(/\]/g, '&#93;')
					.replace(/"/g, '&#34;');
		};

		function init() {
			if ( typeof generator == 'undefined' ) {
				let db_prefix 	= 'wp_';
				let texts  		= {};
				let aiSettings 	= {};

				if( typeof cf7_datasource_admin_settings != 'undefined' ) {
					if ( 'db_prefix' in cf7_datasource_admin_settings ) db_prefix = cf7_datasource_admin_settings['db_prefix'];
					if ( 'sql_generator_texts' in cf7_datasource_admin_settings ) texts = cf7_datasource_admin_settings['sql_generator_texts'];
					if ( 'ai_provider' in cf7_datasource_admin_settings ) aiSettings.provider = cf7_datasource_admin_settings['ai_provider'];
					if ( 'ai_model' in cf7_datasource_admin_settings ) aiSettings.model = cf7_datasource_admin_settings['ai_model'];
					if ( 'ai_api_key' in cf7_datasource_admin_settings ) aiSettings.apiKey = cf7_datasource_admin_settings['ai_api_key'];
					if ( 'ai_providers' in cf7_datasource_admin_settings ) aiSettings.providers = cf7_datasource_admin_settings['ai_providers'];
					if ( 'ai_ajax_nonce' in cf7_datasource_admin_settings ) aiSettings.ajaxNonce = cf7_datasource_admin_settings['ai_ajax_nonce'];
					if ( 'ai_ajax_url' in cf7_datasource_admin_settings ) aiSettings.ajaxUrl = cf7_datasource_admin_settings['ai_ajax_url'];
				}
				generator = new CF7DSSQLQueryGenerator( db_prefix, texts, aiSettings );

				if (aiSettings.provider && aiSettings.provider !== 'local' && aiSettings.provider !== 'wordpress-ai') {
					generator.showCloudFields();
				} else if (!aiSettings.provider || aiSettings.provider === 'local') {
					if (typeof navigator != 'undefined' && navigator.gpu && typeof window != 'undefined' && window.caches) {
						generator.showLocalFields();
					}
				}
			}
		};

		$(document).on('click', '#cf7-ds-sql-generator-icon', function(){
			init();
			$('.cf7-ds-sql-generator-modal').show();
		});

		$(document).on('click', '#cf7-ds-close-generator-dialog', function(){
			$('.cf7-ds-sql-generator-modal').hide();
		});

		$(document).on('change', '#cf7-ds-ai-provider', function(){
			const provider = $(this).val();

			$('#cf7-ds-ai-settings-message').html('');
            $('#cf7-ds-ai-provider-description').html(
				provider in cf7_datasource_admin_settings.ai_providers ?
				cf7_datasource_admin_settings.ai_providers[provider]['description'] : ''
			);

			if (generator) {
				generator.updateModelsForProvider(provider);

				const modelSelect = $('#cf7-ds-ai-model');
				modelSelect.empty().append('<option value="">' + cf7_datasource_admin_settings.sql_generator_texts.select_model + '</option>');

				if (provider !== 'local' && cf7_datasource_admin_settings.ai_providers && cf7_datasource_admin_settings.ai_providers[provider]) {
					const models = cf7_datasource_admin_settings.ai_providers[provider].models;
					for (const [modelId, modelName] of Object.entries(models)) {
						modelSelect.append('<option value="' + modelId + '">' + modelName + '</option>');
					}
					if ( modelSelect.find('option[value="'+generator.getModel()+'"]').length ) {
						modelSelect.val(generator.getModel());
					}
				}
			}
		});

		$(document).on('focus', '#cf7-ds-ai-api-key', function(){
			$(this).attr('type', 'text');
		});

		$(document).on('blur', '#cf7-ds-ai-api-key', function(){
			$(this).attr('type', 'password');
		});

		$(document).on('click', '#cf7-ds-ai-save-settings', async function(){
			const provider = $('#cf7-ds-ai-provider').val();
			const model = $('#cf7-ds-ai-model').val();
			const apiKey = $('#cf7-ds-ai-api-key').val();
			const messageSpan = $('#cf7-ds-ai-settings-message');

			if (provider !== 'local' && provider !== 'wordpress-ai' && (!model || !apiKey)) {
				if (!model) {
					messageSpan.text(cf7_datasource_admin_settings.sql_generator_texts.required_model || 'Please select a model').css('color', 'red');
					return;
				}
				if (!apiKey) {
					messageSpan.text(cf7_datasource_admin_settings.sql_generator_texts.required_api_key || 'Please enter a valid API key').css('color', 'red');
					return;
				}
			}

			try {
				await generator.saveSettings(provider, model, apiKey);
				messageSpan.text(cf7_datasource_admin_settings.sql_generator_texts.settings_saved || 'Settings saved successfully').css('color', 'green');
				setTimeout(() => messageSpan.text(''), 3000);
			} catch (err) {
				messageSpan.text(err.message || (cf7_datasource_admin_settings.sql_generator_texts.settings_error || 'Error saving settings')).css('color', 'red');
			}
		});

		$(document).on('click', '#cf7-ds-generate-query', async function(){
			if ( generator ) {
				let btn = $(this);
				btn.prop('disabled', true)
					.removeClass('button-primary')
					.addClass('button-secondary');

				if( typeof cf7_datasource_admin_settings != 'undefined' && 'sql_generator_button_texts' in cf7_datasource_admin_settings ) {
					btn.text(cf7_datasource_admin_settings.sql_generator_button_texts.inactive);
				}

				let queryContainer = $('#cf7-ds-generated-query');
				try {
					query = await generator.generateQuery( $('#cf7-ds-generator-query-description').val(), queryContainer[0] );
				} catch( err ) {
					alert( err.message || String(err) );
				}
				btn.prop('disabled', false)
					.removeClass('button-secondary')
					.addClass('button-primary');

				if( typeof cf7_datasource_admin_settings != 'undefined' && 'sql_generator_button_texts' in cf7_datasource_admin_settings ) {
					btn.text(cf7_datasource_admin_settings.sql_generator_button_texts.active);
				}
			}
		});

		$(document).on('click', '#cf7-ds-generator-use-query', function(){
			if ( generator && generator.getIsProcessing() ) {
				alert(generator.getTexts()['in_progress']);
				return;
			}

			if ( query.length ) {
				$('[name="cf7-database-query"]').val( query ).trigger( 'update-codemirror' );
			}
			$('#cf7-ds-close-generator-dialog').trigger('click');
		});

		$(document).on('click', '#cf7-ds-generator-test-query', function(){
			if ( query.length ) {
				let recordset = wp.shortcode.next( 'cf7-recordset', $('[name="cf7-recordset"]').val() );
				if (recordset) {
					recordset.shortcode.set('query', query);
					$('.cf7-datasource-database .cf7-recordset-test').trigger('click', recordset.shortcode.string() );
				}
				return;
			}
		});
	}
})()