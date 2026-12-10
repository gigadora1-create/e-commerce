@php
    $isPrecintos = request()->is('precintos*');
    $sessionAlert = session('swal_alert');
    $sessionError = session('error');
    $validationErrors = $errors->any() ? $errors->all() : [];
    $precintoAlert = null;

    if ($isPrecintos && $sessionError) {
        $precintoAlert = [
            'icon' => 'error',
            'title' => 'No fue posible completar la operacion',
            'text' => is_array($sessionError) ? implode(' ', $sessionError) : $sessionError,
            'toast' => false,
        ];
    } elseif ($isPrecintos && $validationErrors !== []) {
        $precintoAlert = [
            'icon' => 'error',
            'title' => 'Revisa los datos',
            'text' => implode(' ', $validationErrors),
            'toast' => false,
        ];
    } elseif ($isPrecintos && session('success')) {
        $precintoAlert = [
            'icon' => 'success',
            'title' => 'Operacion completada',
            'text' => session('success'),
        ];
    }

    $alert = $sessionAlert ?: $precintoAlert;
@endphp

@if ($alert)
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            window.AppAlerts?.notify(@json($alert));
        });
    </script>
@endif
