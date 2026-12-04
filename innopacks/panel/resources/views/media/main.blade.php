@prepend('header')
  <script src="{{ asset('vendor/vue/3.5/vue.global' . (config('app.debug') ? '' : '.prod') . '.js') }}"></script>
  <script src="{{ asset('vendor/element-plus/index.full.js') }}"></script>
  <link rel="stylesheet" href="{{ asset('vendor/element-plus/index.css') }}">
  <script src="{{ asset('vendor/element-plus/icons.min.js') }}"></script>
  @if(str_starts_with(panel_locale_code(), 'zh'))
  <script src="{{ asset('vendor/element-plus/zh-cn.js') }}"></script>
  @endif
@endprepend

@prepend('header')
  @php($enabledDrivers = $enabled_drivers ?? ['local'])
  @php($extraDrivers = $extra_drivers ?? [])
  @php($mediaConfig = $config ?? [])
  <meta name="api-token" content="{{ auth()->user()->api_token ?? '' }}">
  <script>
    window.mediaConfig = Object.freeze({
      driver: '{{ $mediaConfig['driver'] ?? 'local' }}',
      endpoint: '{{ $mediaConfig['endpoint'] ?? '' }}',
      bucket: '{{ $mediaConfig['bucket'] ?? '' }}',
      baseUrl: '{{ $mediaConfig['baseUrl'] ?? config('app.url') }}',
      enabledDrivers: @json($enabledDrivers),
      extraDrivers: @json($extraDrivers),
      multiple: {{ ($multiple ?? false) ? 'true' : 'false' }},
      type: '{{ $type ?? 'all' }}',
      uploadMaxFileSize: '{{ $uploadMaxFileSize ?? "unknown" }}',
      postMaxSize: '{{ $postMaxSize ?? "unknown" }}'
    });
  </script>
  {{-- 扩展驱动 JS（cmspacks/panel#3）：每个注册驱动一个 script 标签；零注册零渲染 --}}
  @foreach ($extraDrivers as $extraDriver)
    <script src="{{ $extraDriver['js_url'] }}"></script>
  @endforeach
@endprepend

@include('panel::media.partials._header')

@include('panel::media.partials._content')

@include('panel::media.partials._footer')
