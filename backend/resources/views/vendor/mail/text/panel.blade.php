{{-- Version texte : le retour à la ligne HTML des encadrés n'y a pas de sens. --}}
{!! str_replace('<br>', '', $slot) !!}
