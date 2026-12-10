import axios from 'axios';

const TOKEN_KEY = 'game_portal_token';

// Older versions kept the token in localStorage, where it outlived the browser session
localStorage.removeItem(TOKEN_KEY);

// sessionStorage is wiped by the browser when the tab is closed
export const tokenStorage = {
    get: () => sessionStorage.getItem(TOKEN_KEY),
    set: (token) => sessionStorage.setItem(TOKEN_KEY, token),
    clear: () => sessionStorage.removeItem(TOKEN_KEY),
};

const apiClient = axios.create({
    baseURL: import.meta.env.VITE_API_BASE_URL,
    headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
    },
});

apiClient.interceptors.request.use((config) => {
    const token = tokenStorage.get();
    if (token) {
        config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
});

// Token expired or was revoked: let the auth store sign the user out
apiClient.interceptors.response.use(undefined, (error) => {
    if (error.response?.status === 401) {
        window.dispatchEvent(new Event('auth:expired'));
    }
    return Promise.reject(error);
});

export default apiClient;
