{{-- Pagos con claves de prueba de la pasarela: se dice antes de pagar, para que nadie escriba su tarjeta real. --}}
@if (\App\Pagos\CobroEnLinea::esDePrueba())
    <p {{ $attributes->class('m-0 rounded border border-aviso-500 bg-aviso-100 px-3 py-2 text-14 text-ink') }} role="note">
        <strong>Pagos en modo de prueba: no se cobra dinero real.</strong>
        No escribas una tarjeta verdadera. Para probar el pago usa la tarjeta 4242 4242 4242 4242, con cualquier fecha futura y cualquier código de 3 cifras.
    </p>
@endif
