<template>
    <AuthLayout title="Registration" :back_href="route('login')">

        <div ref="form" class="card-body">


			<form class="v-flex space-y-2" @submit.prevent="submit">
				<div class="label-group">
					<label class="form-label" for="register-name">{{ $t('First Name')}}</label>
					<input id="register-name" ref="name" type="text" autocomplete="name" v-model="form_data.name" class="form-control md:form-control-lg"/>
					<p v-if="form_data_errors.name" class="form-error" >{{ form_data_errors.name }}</p>
				</div>
				<div class="label-group">
					<label class="form-label" for="register-email">{{ $t('Your email')}}</label>
					<input id="register-email" ref="email" type="email" autocomplete="email" v-model="form_data.email" class="form-control md:form-control-lg"/>
					<p v-if="form_data_errors.email" class="form-error" >{{ form_data_errors.email }}</p>
				</div>
				<!-- Телефон переехал в форму создания компании (после регистрации) -->
				<!-- <div class="label-group">
					<label class="form-label" for="register-phone">{{ $t('Phone')}}</label>
					<input id="register-phone" ref="phone" type="tel" autocomplete="tel" placeholder="+380501234567" v-model="form_data.phone" class="form-control md:form-control-lg"/>
					<p v-if="form_data_errors.phone" class="form-error" >{{ form_data_errors.phone }}</p>
				</div> -->
				<div class="label-group">
					<label class="form-label" for="register-password">{{ $t('Password')}}</label>
					<PasswordInput id="register-password" ref="password" autocomplete="new-password" v-model="form_data.password" v-model:visible="password_visible" class="form-control md:form-control-lg" aria-describedby="register-password-hint"/>
					<!-- Требование к паролю видно до ошибки, а не появляется вместо неё после отправки. -->
					<p id="register-password-hint" class="text-sm text-secondary">{{ $t('must be at least {length} characters', { length: 8 }) }}</p>
					<p v-if="form_data_errors.password" class="form-error" >{{ form_data_errors.password }}</p>
				</div>
				<div class="label-group">
					<label class="form-label" for="register-password-confirmation">{{ $t('Confirmation')}}</label>
					<PasswordInput id="register-password-confirmation" ref="password_confirmation" autocomplete="new-password" v-model="form_data.password_confirmation" :reveal="false" :visible="password_visible" class="form-control md:form-control-lg"  @keydown.enter="submit()"/>
					<p v-if="form_data_errors.password_confirmation" class="form-error" >{{ form_data_errors.password_confirmation }}</p>
				</div>

				<div v-if="captcha" class="label-group">
					<CaptchaWidget ref="captcha" v-model="form_data.captcha_token" :site_key="captcha.site_key" action="register" />
					<p v-if="form_data_errors.captcha_token" class="form-error" >{{ form_data_errors.captcha_token }}</p>
				</div>

				<button
					type="submit"
					class="w-full button primary-button button-lg text-md !mt-4"
					:class="$inprogress.value && 'spinner'"
					>{{ $t('Sign up')}}
				</button>
			</form>

			<!-- Register with Google / Apple -->
			<SocialAuthButtons />

        </div>

    </AuthLayout>
</template>

<script>
    import { Link, router } from '@inertiajs/vue3';      

    import sharedMixins     from '@/js/_sharedMixins.js'
    import _formMixins     from '@/js/_formMixins';

    import AuthLayout          from '../../layouts/AuthLayout.vue';
    import SocialAuthButtons   from './SocialAuthButtons.vue';
    import PasswordInput       from '@/js/Elements/Forms/PasswordInput.vue';
    import CaptchaWidget       from './CaptchaWidget.vue';

    export default {
        mixins: [sharedMixins, _formMixins],
        components: { AuthLayout, Link, SocialAuthButtons, PasswordInput, CaptchaWidget },
        props: {
            // Настройки проверки «не робот»; null - проверка выключена.
            captcha: {
                type: Object,
                default: null,
            },
        },
        data() {
            return {
                password_visible: false,
                validationRules: {
                    // Без нижней границы длины: реальные короткие имена (Ян, Лев) — не ошибка.
                    name:                   'required',
                    email:                  'required|email',
                    // phone:                  'phone', // поле перенесено в форму создания компании
                    password:               'required|password',
                    password_confirmation:  'required|confirmed:password'
                },
            }
        },
        mounted() {
            this.$nextTick(() => {
                // this.$refs.name.focus();
            });
            // this.form_data.name="Andrew"
            // this.form_data.email="sergps7@gmail.com"
            // this.form_data.password="12345678"
            // this.form_data.password_confirmation="12345678"
        },
        methods: {
            submit: async function(e) {
                if ( !await this.validateForm() )
                    return false;

                // Без пройденной проверки сервер форму не примет - не отправляем зря.
                if ( this.captcha && !this.form_data.captcha_token ) {
                    this.form_data_errors.captcha_token = this.$t('Confirm that you are not a robot');
                    return false;
                }

                this.form_data.locale = this.$i18n.locale;
                router.post( route('register'), this.form_data, {
                    onError: (errors) => {
                        // Токен уже потрачен на этой отправке - для следующей нужен новый.
                        this.$refs.captcha?.reset();
                        if (errors.error)
                            this.$toast.error(errors.error);
                        this.outputErrors(errors);                   
                    },
                    preserveScroll: true,
                    preserveState: true,
                });
            }
        }
    }
</script>
