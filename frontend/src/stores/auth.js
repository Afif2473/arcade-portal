import { defineStore } from 'pinia';
import { ref, computed } from 'vue';
import apiClient, { tokenStorage } from '../api/client';

export const useAuthStore = defineStore('auth', () => {
    const user = ref(null);
    const token = ref(tokenStorage.get());

    const isAuthenticated = computed(() => !!token.value);
    const isDeveloper = computed(() => user.value?.role === 'developer' || user.value?.role === 'admin');
    const isAdmin = computed(() => user.value?.role === 'admin');

    function startSession(data) {
        token.value = data.token;
        user.value = data.user;
        tokenStorage.set(data.token);
        return user.value;
    }

    function clearSession() {
        token.value = null;
        user.value = null;
        tokenStorage.clear();
    }

    window.addEventListener('auth:expired', clearSession);

    async function fetchUser() {
        if (!token.value) {
            user.value = null;
            return null;
        }
        try {
            const response = await apiClient.get('/user');
            user.value = response.data;
            return user.value;
        } catch (err) {
            logout();
            return null;
        }
    }

    async function login(loginIdentifier, password) {
        const response = await apiClient.post('/auth/login', {
            login: loginIdentifier,
            password: password
        });

        return startSession(response.data);
    }

    async function register(username, email, password, role = 'player') {
        const response = await apiClient.post('/auth/register', {
            username,
            email,
            password,
            role
        });

        return startSession(response.data);
    }

    async function logout() {
        try {
            if (token.value) {
                await apiClient.post('/auth/logout');
            }
        } catch (err) {
            // Ignore failure on server logout
        } finally {
            clearSession();
        }
    }

    return {
        user,
        token,
        isAuthenticated,
        isDeveloper,
        isAdmin,
        fetchUser,
        login,
        register,
        logout,
    };
});
