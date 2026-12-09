// Keep in sync with resources/views/components/task-status-badge.blade.php; Tailwind only scans Blade files,
// so every class used here must also appear there.
const BADGE_BASE_CLASSES = 'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium';
const STATUS_BADGE_CLASSES = {
    todo: 'bg-gray-100 text-gray-800',
    in_progress: 'bg-blue-100 text-blue-800',
    done: 'bg-green-100 text-green-800',
};
const OVERDUE_CLASSES = ['text-red-600', 'font-medium'];
const ON_TIME_CLASSES = ['text-gray-500'];
const DONE = 'done';
const GENERIC_ERROR = 'Could not update the status. Please try again.';

class StatusUpdateError extends Error {}

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

function showError(row, message) {
    const error = row?.querySelector('[data-task-status-error]');
    if (!error) return;

    error.textContent = message;
    error.classList.toggle('hidden', message === '');
}

function updateBadge(row, select, status) {
    const badge = row?.querySelector('[data-task-status-badge]');
    if (!badge) return;

    const option = Array.from(select.options).find((candidate) => candidate.value === status);
    badge.textContent = option ? option.textContent.trim() : status;
    badge.className = `${BADGE_BASE_CLASSES} ${STATUS_BADGE_CLASSES[status] ?? STATUS_BADGE_CLASSES.todo}`;
}

function updateDueDate(row, status) {
    const due = row?.querySelector('[data-task-due]');
    if (!due) return;

    const overdue = due.dataset.pastDue === '1' && status !== DONE;
    due.classList.remove(...OVERDUE_CLASSES, ...ON_TIME_CLASSES);
    due.classList.add(...(overdue ? OVERDUE_CLASSES : ON_TIME_CLASSES));
}

async function errorMessage(response) {
    try {
        const body = await response.json();
        return body.errors?.status?.[0] ?? body.message ?? GENERIC_ERROR;
    } catch {
        return GENERIC_ERROR;
    }
}

async function changeStatus(select) {
    const row = select.closest('[data-task-row]');
    const previous = select.dataset.previous ?? select.value;
    const requested = select.value;

    showError(row, '');
    select.disabled = true;

    try {
        const response = await fetch(select.dataset.url, {
            method: 'PATCH',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({ status: requested }),
        });

        if (!response.ok) {
            throw new StatusUpdateError(await errorMessage(response));
        }

        const body = await response.json();
        const status = body?.data?.status ?? requested;

        select.value = status;
        select.dataset.previous = status;
        updateBadge(row, select, status);
        updateDueDate(row, status);
    } catch (error) {
        select.value = previous;
        showError(row, error instanceof StatusUpdateError ? error.message : GENERIC_ERROR);
    } finally {
        select.disabled = false;
    }
}

document.addEventListener('change', (event) => {
    const select = event.target instanceof Element ? event.target.closest('[data-task-status]') : null;
    if (!select) return;

    changeStatus(select);
});
