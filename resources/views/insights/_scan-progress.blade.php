@push('scripts')
<script>
(() => {
    const scan = document.getElementById('run-scan');
    if (!scan) return;
    const status = document.getElementById('scan-status');
    const check = async (start = false) => {
        try {
            const response = await fetch(start ? scan.dataset.run : scan.dataset.status, {
                method: start ? 'POST' : 'GET',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            });
            if (!response.ok) throw new Error();
            const progress = await response.json();
            if (progress.state === 'running') {
                status.textContent = progress.stage + '…';
                setTimeout(check, 3000);
                return;
            }
            if (progress.state !== 'done') throw new Error();
            const next = new URL(location.href);
            next.searchParams.delete('page');
            @if(isset($selection))
                next.searchParams.set('selection', @json($selection));
            @endif
            location.replace(next);
        } catch {
            status.textContent = 'Could not confirm the scan. Reload to check progress or try again later.';
            scan.disabled = false;
        }
    };
    scan.addEventListener('click', () => {
        scan.disabled = true;
        status.textContent = 'Checking the latest feeds…';
        check(true);
    });
    if (@json($running)) check();
})();
</script>
@endpush
