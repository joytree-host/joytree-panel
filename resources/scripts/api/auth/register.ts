import http from '@/api/http';
import { LoginResponse } from '@/api/auth/login';

export interface RegisterData {
    username: string;
    password: string;
    passwordConfirmation: string;
    recaptchaData?: string | null;
}

/**
 * Joytree: create an account with only a username and a password. The server logs the new account in right away.
 */
export default ({ username, password, passwordConfirmation, recaptchaData }: RegisterData): Promise<LoginResponse> => {
    return new Promise((resolve, reject) => {
        http.get('/sanctum/csrf-cookie')
            .then(() =>
                http.post('/auth/register', {
                    username,
                    password,
                    // eslint-disable-next-line camelcase
                    password_confirmation: passwordConfirmation,
                    'g-recaptcha-response': recaptchaData,
                })
            )
            .then((response) => {
                if (!(response.data instanceof Object)) {
                    return reject(new Error('An error occurred while creating the account.'));
                }

                return resolve({
                    complete: response.data.data.complete,
                    intended: response.data.data.intended || undefined,
                });
            })
            .catch(reject);
    });
};
