Shopware.Component.override('sw-extension-config', {
    methods: {
        createNotificationError(config) {
            const response = config.message?.response;
            if (this.namespace === 'HardalAnalytics' && response?.status === 400) {
                const detail = response.data?.errors?.[0]?.detail;
                // Only pass plain Hardal validation text to the notification renderer.
                if (typeof detail === 'string' && detail.startsWith('Invalid Hardal ') && !/[<>&]/.test(detail)) {
                    config = { ...config, message: detail };
                }
            }

            return Shopware.Mixin.getByName('notification').methods.createNotificationError.call(this, config);
        },
    },
});
