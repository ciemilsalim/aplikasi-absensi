@props([
    'device' => null,
    'userAgent' => null,
])

@php
    $category = \App\Services\Attendance\DeviceDetectorService::resolveDeviceCategory($device, $userAgent);
@endphp

@switch($category)
    @case('windows')
        {{-- Windows 4-pane logo --}}
        <svg {{ $attributes->merge(['class' => 'text-sky-500 dark:text-sky-400']) }} data-device-icon="windows" aria-hidden="true" viewBox="0 0 24 24" fill="currentColor">
            <path d="M3 5.5L10.5 4.4V11.3H3V5.5ZM11.5 4.2L21 2.8V11.3H11.5V4.2ZM3 12.3H10.5V19.3L3 18.2V12.3ZM11.5 12.3H21V20.8L11.5 19.5V12.3Z" />
        </svg>
        @break

    @case('android')
        {{-- Android icon --}}
        <svg {{ $attributes->merge(['class' => 'text-emerald-500 dark:text-emerald-400']) }} data-device-icon="android" aria-hidden="true" viewBox="0 0 24 24" fill="currentColor">
            <path d="M16.61 7.62L18.27 4.74C18.41 4.5 18.33 4.19 18.09 4.05C17.85 3.91 17.54 3.99 17.4 4.23L15.72 7.15C14.59 6.64 13.33 6.35 12 6.35C10.67 6.35 9.41 6.64 8.28 7.15L6.6 4.23C6.46 3.99 6.15 3.91 5.91 4.05C5.67 4.19 5.59 4.5 5.73 4.74L7.39 7.62C4.76 9.05 3 11.73 3 14.85H21C21 11.73 19.24 9.05 16.61 7.62ZM8.5 12.35C7.95 12.35 7.5 11.9 7.5 11.35C7.5 10.8 7.95 10.35 8.5 10.35C9.05 10.35 9.5 10.8 9.5 11.35C9.5 11.9 9.05 12.35 8.5 12.35ZM15.5 12.35C14.95 12.35 14.5 11.9 14.5 11.35C14.5 10.8 14.95 10.35 15.5 10.35C16.05 10.35 16.5 10.8 16.5 11.35C16.5 11.9 16.05 12.35 15.5 12.35ZM4 16H20V17.5C20 18.88 18.88 20 17.5 20H6.5C5.12 20 4 18.88 4 17.5V16Z" />
        </svg>
        @break

    @case('iphone')
        {{-- Smartphone / iPhone icon --}}
        <svg {{ $attributes->merge(['class' => 'text-indigo-500 dark:text-indigo-400']) }} data-device-icon="iphone" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 1.5H8.25A2.25 2.25 0 0 0 6 3.75v16.5a2.25 2.25 0 0 0 2.25 2.25h7.5A2.25 2.25 0 0 0 18 20.25V3.75a2.25 2.25 0 0 0-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 18.75h3" />
        </svg>
        @break

    @case('ipad')
        {{-- Tablet / iPad icon --}}
        <svg {{ $attributes->merge(['class' => 'text-violet-500 dark:text-violet-400']) }} data-device-icon="ipad" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
            <rect x="4" y="2.25" width="16" height="19.5" rx="2.25" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 18.75h1.5" />
        </svg>
        @break

    @case('mac')
        {{-- Apple / Mac icon --}}
        <svg {{ $attributes->merge(['class' => 'text-slate-700 dark:text-slate-200']) }} data-device-icon="mac" aria-hidden="true" viewBox="0 0 24 24" fill="currentColor">
            <path d="M16.365 1.43c0 1.14-.493 2.27-1.177 3.08-.744.9-1.99 1.57-2.987 1.57-.12 0-.23-.02-.3-.03-.01-.06-.04-.22-.04-.39 0-1.15.572-2.27 1.206-2.98.804-.94 2.142-1.64 3.248-1.68.03.13.05.28.05.43ZM20.665 17.5c-.462 1.07-.997 2.04-1.693 2.91-.864 1.08-1.572 1.83-2.55 1.85-.943.02-1.58-.57-2.633-.57-1.053 0-1.737.55-2.616.59-1.015.04-1.787-.84-2.656-1.92-1.456-1.81-2.567-5.11-1.073-7.7.74-1.28 2.063-2.09 3.498-2.11 1.093-.02 2.126.74 2.794.74.668 0 1.923-.91 3.243-.78.553.02 2.104.22 3.102 1.68-.08.05-1.852 1.08-1.833 3.23.02 2.57 2.256 3.43 2.28 3.44-.02.07-.356 1.22-.962 2.64Z" />
        </svg>
        @break

    @case('chromebook')
        {{-- Laptop / Chromebook icon --}}
        <svg {{ $attributes->merge(['class' => 'text-amber-500 dark:text-amber-400']) }} data-device-icon="chromebook" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6.5A2.5 2.5 0 0 1 6.5 4h11A2.5 2.5 0 0 1 20 6.5V16H4V6.5Zm-2 11h20l-1.2 2.25a1.5 1.5 0 0 1-1.32.75H4.52a1.5 1.5 0 0 1-1.32-.75L2 17.5Z" />
        </svg>
        @break

    @case('linux')
        {{-- Linux / Terminal icon --}}
        <svg {{ $attributes->merge(['class' => 'text-orange-500 dark:text-orange-400']) }} data-device-icon="linux" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
            <path stroke-linecap="round" stroke-linejoin="round" d="m6.75 7.5 3 2.25-3 2.25m4.5 0h3m-9 8.25h13.5A2.25 2.25 0 0 0 21 18V6a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 6v12a2.25 2.25 0 0 0 2.25 2.25Z" />
        </svg>
        @break

    @default
        {{-- Generic device icon --}}
        <svg {{ $attributes->merge(['class' => 'text-slate-500 dark:text-slate-400']) }} data-device-icon="unknown" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 0 1-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0 1 15 18.257V17.25m6-12V15a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 15V5.25m18 0A2.25 2.25 0 0 0 18.75 3H5.25A2.25 2.25 0 0 0 3 5.25m18 0V12a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 12V5.25" />
        </svg>
@endswitch
