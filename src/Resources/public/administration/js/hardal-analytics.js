Shopware.Component.override('sw-extension-config', {
    methods: {
        createNotificationError(config) {
            const response = config.message?.response;
            if (this.namespace === 'HardalAnalytics' && response?.status === 400) {
                const detail = response.data?.errors?.[0]?.detail;
                // Only pass plain Hardal validation text to the notification renderer.
                if (typeof detail === 'string' && detail.startsWith('Invalid Hardal ') && !/[<>&]/.test(detail)) {
                    // 6.6 exposes Store but still keeps notifications in Vuex until 6.7.
                    const vuex = this.$store?.state?.notification;
                    const store = vuex ?? Shopware.Store.get('notification');
                    // Shopware assigns the visible toast a separate UUID from its history entry.
                    for (const toast of Object.values(store.growlNotifications)) {
                        if (toast.hardalValidationError) {
                            if (vuex) {
                                this.$store.commit('notification/removeGrowlNotification', toast);
                            } else {
                                store.removeGrowlNotification(toast);
                            }
                        }
                    }
                    config = { ...config, message: detail, hardalValidationError: true };
                }
            }

            return Shopware.Mixin.getByName('notification').methods.createNotificationError.call(this, config);
        },
    },
});
