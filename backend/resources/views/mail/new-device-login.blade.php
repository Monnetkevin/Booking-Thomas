<x-mail::message :reason="$reason">
# {{ __('security.new_device.title') }}

{{ __('security.new_device.intro', ['name' => $name]) }}

- {{ __('security.new_device.when', ['date' => $date]) }}
- {{ __('security.new_device.device', ['device' => $device]) }}
- {{ __('security.new_device.ip', ['ip' => $ip]) }}

{{ __('security.new_device.ok') }}

{{ __('security.new_device.not_you') }}
</x-mail::message>
