{{-- «Adicionar ao calendário»: Google Calendar (Android) ou ficheiro .ics (iPhone e outros). --}}
@if (\App\Support\CalendarEvent::available($booking))
    <flux:dropdown position="bottom" align="start">
        <flux:button size="sm" icon="calendar-days" icon:trailing="chevron-down">Adicionar ao calendário</flux:button>
        <flux:menu>
            <flux:menu.item icon="globe-alt" :href="\App\Support\CalendarEvent::googleUrl($booking)" target="_blank" rel="noopener">Google Calendar (Android)</flux:menu.item>
            <flux:menu.item icon="device-phone-mobile" :href="route('booking.calendar', $booking->manage_token)">iPhone, Outlook ou outro</flux:menu.item>
        </flux:menu>
    </flux:dropdown>
@endif
