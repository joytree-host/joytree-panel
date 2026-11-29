import React, { useEffect, useRef, useState } from 'react';
import { Link, Redirect } from 'react-router-dom';
import register from '@/api/auth/register';
import LoginFormContainer from '@/components/auth/LoginFormContainer';
import { useStoreState } from 'easy-peasy';
import { Formik, FormikHelpers } from 'formik';
import { object, ref as yupRef, string } from 'yup';
import Field from '@/components/elements/Field';
import tw from 'twin.macro';
import Button from '@/components/elements/Button';
import Reaptcha from 'reaptcha';
import useFlash from '@/plugins/useFlash';

interface Values {
    username: string;
    password: string;
    passwordConfirmation: string;
}

// Same rule as the server: starts and ends with a letter or number, and only has letters, numbers, dashes,
// underscores and periods in between.
const USERNAME_REGEX = /^[a-z0-9]([\w.-]+)[a-z0-9]$/i;

const RegisterContainer = () => {
    const recaptchaRef = useRef<Reaptcha>(null);
    const [token, setToken] = useState('');

    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const { enabled: recaptchaEnabled, siteKey } = useStoreState((state) => state.settings.data!.recaptcha);
    const { enabled: signupEnabled, startingCoins } = useStoreState((state) => state.settings.data!.signup);

    useEffect(() => {
        clearFlashes();
    }, []);

    if (!signupEnabled) {
        return <Redirect to={'/auth/login'} />;
    }

    const onSubmit = (values: Values, { setSubmitting }: FormikHelpers<Values>) => {
        clearFlashes();

        // Same flow as the login form: get a captcha token first, then the captcha callback submits again.
        if (recaptchaEnabled && !token) {
            recaptchaRef.current!.execute().catch((error) => {
                console.error(error);

                setSubmitting(false);
                clearAndAddHttpError({ error });
            });

            return;
        }

        register({ ...values, recaptchaData: token })
            .then((response) => {
                // The account is created and logged in, so a full page load puts the panel in front of them.
                // @ts-expect-error this is valid
                window.location = response.intended || '/';
            })
            .catch((error) => {
                console.error(error);

                setToken('');
                if (recaptchaRef.current) recaptchaRef.current.reset();

                setSubmitting(false);
                clearAndAddHttpError({ error });
            });
    };

    return (
        <Formik
            onSubmit={onSubmit}
            initialValues={{ username: '', password: '', passwordConfirmation: '' }}
            validationSchema={object().shape({
                username: string()
                    .required('Choose a username.')
                    .min(3, 'Your username must be at least 3 characters.')
                    .max(32, 'Your username can be at most 32 characters.')
                    .matches(
                        USERNAME_REGEX,
                        'Use only letters, numbers, dashes, underscores and periods, starting and ending with a letter or number.'
                    ),
                password: string()
                    .required('Choose a password.')
                    .min(8, 'Your password must be at least 8 characters.'),
                passwordConfirmation: string()
                    .required('Type your password again.')
                    .oneOf([yupRef('password')], 'The passwords do not match.'),
            })}
        >
            {({ isSubmitting, setSubmitting, submitForm }) => (
                <LoginFormContainer title={'Create your account'} css={tw`w-full flex`}>
                    {startingCoins > 0 && (
                        <p css={tw`text-sm text-neutral-700 mb-4`}>
                            Pick a username and a password. That is all. You start with{' '}
                            <strong>{startingCoins} free coins</strong> to create your first server.
                        </p>
                    )}
                    <Field
                        light
                        type={'text'}
                        label={'Username'}
                        name={'username'}
                        autoComplete={'username'}
                        autoCapitalize={'none'}
                        disabled={isSubmitting}
                    />
                    <div css={tw`mt-6`}>
                        <Field
                            light
                            type={'password'}
                            label={'Password'}
                            name={'password'}
                            autoComplete={'new-password'}
                            description={'At least 8 characters.'}
                            disabled={isSubmitting}
                        />
                    </div>
                    <div css={tw`mt-6`}>
                        <Field
                            light
                            type={'password'}
                            label={'Confirm password'}
                            name={'passwordConfirmation'}
                            autoComplete={'new-password'}
                            disabled={isSubmitting}
                        />
                    </div>
                    <div css={tw`mt-6`}>
                        <Button type={'submit'} size={'xlarge'} isLoading={isSubmitting} disabled={isSubmitting}>
                            Create account
                        </Button>
                    </div>
                    {recaptchaEnabled && (
                        <Reaptcha
                            ref={recaptchaRef}
                            size={'invisible'}
                            sitekey={siteKey || '_invalid_key'}
                            onVerify={(response) => {
                                setToken(response);
                                submitForm();
                            }}
                            onExpire={() => {
                                setSubmitting(false);
                                setToken('');
                            }}
                        />
                    )}
                    <div css={tw`mt-6 text-center`}>
                        <Link
                            to={'/auth/login'}
                            css={tw`text-xs text-neutral-500 tracking-wide no-underline uppercase hover:text-neutral-600`}
                        >
                            Already have an account? Log in
                        </Link>
                    </div>
                </LoginFormContainer>
            )}
        </Formik>
    );
};

export default RegisterContainer;
