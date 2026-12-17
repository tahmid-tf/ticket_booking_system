/** After a failed submit, bring the first field with an error into view; long forms hide it otherwise. */
export function focusFirstError(): void {
    requestAnimationFrame(() => {
        const field = document.querySelector<HTMLElement>('[aria-invalid="true"]');

        field?.focus({ preventScroll: true });
        field?.scrollIntoView({ block: 'center' });
    });
}
