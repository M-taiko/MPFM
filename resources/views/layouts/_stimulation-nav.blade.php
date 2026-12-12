{{-- Stimulation department navigation. Shown to anyone with a stimulation job (admin, supervisor, operator, assistant, helper). --}}
@php
    $stimAccess = app(\App\Domains\Stimulation\Services\StimulationAccess::class);
    $stimLevel = auth()->check() ? $stimAccess->level(auth()->user()) : null;
    $stimItem = fn ($icon, $label, $href, $active) =>
        '<li class="slide"><a class="side-menu__item ' . ($active ? 'active' : '') . '" href="' . e($href) . '">'
        . '<i class="side-menu__icon fe ' . e($icon) . '"></i><span class="side-menu__label">' . e($label) . '</span></a></li>';
@endphp
@if($stimLevel !== null)
<li class="side-item side-item-category">Stimulation</li>
{!! $stimItem('fe-zap', 'Dashboard', route('stimulation.dashboard'), request()->routeIs('stimulation.dashboard')) !!}
{!! $stimItem('fe-package', 'Packages', route('stimulation.packages.index'), request()->routeIs('stimulation.packages.*')) !!}
{!! $stimItem('fe-activity', 'Operations', route('stimulation.operations.index'), request()->routeIs('stimulation.operations.*')) !!}
{!! $stimItem('fe-tool', 'Equipment', route('stimulation.equipment.index'), request()->routeIs('stimulation.equipment.*')) !!}
{!! $stimItem('fe-droplet', 'Chemicals', route('stimulation.chemicals.index'), request()->routeIs('stimulation.chemicals.*')) !!}
{!! $stimItem('fe-repeat', 'Stock movements', route('stimulation.stock.index'), request()->routeIs('stimulation.stock.*')) !!}
{!! $stimItem('fe-inbox', 'Supply requests', route('stimulation.requests.index'), request()->routeIs('stimulation.requests.*')) !!}
@endif
