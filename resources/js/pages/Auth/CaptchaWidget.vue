<template>
	<div class="captcha-widget v-flex space-y-1">
		<!-- Высота виджета зарезервирована заранее, чтобы форма не прыгала при его загрузке. -->
		<div ref="container" class="min-h-[65px]"></div>
		<p v-if="problem" class="form-error">{{ $t(problem) }}</p>
	</div>
</template>

<script>
	const TURNSTILE_SCRIPT = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

	// Скрипт Cloudflare грузится один раз на вкладку: повторный заход на экран ждёт ту же загрузку.
	let turnstile_loading = null;

	function loadTurnstile() {
		if ( window.turnstile )
			return Promise.resolve(window.turnstile);

		if ( !turnstile_loading ) {
			turnstile_loading = new Promise((resolve, reject) => {
				const script = document.createElement('script');
				script.src = TURNSTILE_SCRIPT;
				script.async = true;
				script.onload = () => resolve(window.turnstile);
				script.onerror = () => {
					// Следующий заход на экран попробует загрузить заново.
					turnstile_loading = null;
					reject(new Error('Turnstile script failed to load'));
				};
				document.head.appendChild(script);
			});
		}

		return turnstile_loading;
	}

	export default {
		name: 'CaptchaWidget',
		props: {
			site_key: {
				type: String,
				required: true,
			},
			action: {
				type: String,
				default: '',
			},
			modelValue: {
				type: String,
				default: '',
			},
		},
		emits: ['update:modelValue'],
		data() {
			return {
				widget_id: null,
				problem: '',
			}
		},
		methods: {
			async render() {
				let turnstile;

				try {
					turnstile = await loadTurnstile();
				} catch (e) {
					this.problem = 'captcha-load-failed';
					return;
				}

				// Экран могли покинуть, пока грузился скрипт.
				if ( !this.$refs.container || !turnstile )
					return;

				const options = {
					sitekey:  this.site_key,
					language: this.$i18n.locale,
					theme:    'auto',
					size:     'flexible',
					callback: (token) => {
						this.problem = '';
						this.$emit('update:modelValue', token);
					},
					// Просроченный токен виджет обновляет сам, старый уже не годится.
					'expired-callback': () => this.$emit('update:modelValue', ''),
					'error-callback': () => this.$emit('update:modelValue', ''),
					'unsupported-callback': () => {
						this.problem = 'captcha-unsupported';
					},
				};

				if ( this.action )
					options.action = this.action;

				this.widget_id = turnstile.render(this.$refs.container, options);
			},

			// Токен одноразовый: после каждой отправки формы, даже неудачной, нужен новый.
			reset() {
				this.$emit('update:modelValue', '');

				if ( window.turnstile && this.widget_id !== null )
					window.turnstile.reset(this.widget_id);
			},
		},
		mounted() {
			this.render();
		},
		beforeUnmount() {
			if ( window.turnstile && this.widget_id !== null )
				window.turnstile.remove(this.widget_id);
		},
	}
</script>
