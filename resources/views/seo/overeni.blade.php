{{-- Ověření webu ve vyhledávačích (config/vyhledavace.php, App\Support\Vyhledavace\Overeni) – jen v produkci. --}}
@foreach (\App\Support\Vyhledavace\Overeni::znacky() as $nazev => $obsah)
<meta name="{{ $nazev }}" content="{{ $obsah }}">
@endforeach
