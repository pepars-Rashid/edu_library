<button
    type="button"
    @click="
        const html = document.documentElement;
        const nextDark = !html.classList.contains('dark');
        html.classList.toggle('dark', nextDark);
        localStorage.theme = nextDark ? 'dark' : 'light';
    "
    class="inline-flex size-9 items-center justify-center rounded-md text-foreground/80 hover:bg-accent hover:text-accent-foreground"
    aria-label="Toggle theme"
>
    <x-ui.icon name="sun" class="size-4 dark:hidden" />
    <x-ui.icon name="moon" class="hidden size-4 dark:block" />
</button>