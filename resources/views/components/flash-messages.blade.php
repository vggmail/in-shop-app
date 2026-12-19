@if(session('success'))
<script>
    document.addEventListener('DOMContentLoaded', function() {
        Swal.fire({
            icon: 'success',
            title: 'Done!',
            text: @json(session('success')),
            timer: 3000,
            showConfirmButton: false,
            showCloseButton: true,
            toast: true,
            position: 'top-end',
            timerProgressBar: true
        });
    });
</script>
@endif

@if(session('error'))
<script>
    document.addEventListener('DOMContentLoaded', function() {
        Swal.fire({
            icon: 'error',
            title: 'Oops!',
            text: @json(session('error')),
            confirmButtonColor: '#ef4444',
            showCloseButton: true
        });
    });
</script>
@endif

@if(session('warning'))
<script>
    document.addEventListener('DOMContentLoaded', function() {
        Swal.fire({
            icon: 'warning',
            title: 'Wait!',
            text: @json(session('warning')),
            confirmButtonColor: '#f59e0b',
            showCloseButton: true
        });
    });
</script>
@endif

@if($errors->any())
<script>
    document.addEventListener('DOMContentLoaded', function() {
        Swal.fire({
            icon: 'error',
            title: 'Check Form Errors',
            html: {{ Illuminate\Support\Js::from('<ul style="text-align: left; font-size: 0.9rem;">'.collect($errors->all())->map(fn ($error) => '<li>'.e($error).'</li>')->implode('').'</ul>') }},
            confirmButtonColor: '#ef4444',
            showCloseButton: true
        });
    });
</script>
@endif
