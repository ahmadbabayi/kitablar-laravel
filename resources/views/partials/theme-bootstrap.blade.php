<script>
    // Apply the remembered theme before first paint so a dark visit never
    // flashes light. Dark is the default when nothing valid is stored,
    // regardless of the device preference. The public site and the admin
    // panel share this script and the same storage key.
    (function () {
        var preference = 'dark';
        try {
            var stored = window.localStorage.getItem('kitablar-theme');
            if (stored === 'dark' || stored === 'light' || stored === 'system') {
                preference = stored;
            }
        } catch (error) {
            preference = 'dark';
        }
        document.documentElement.setAttribute('data-theme', preference);
    })();
</script>
