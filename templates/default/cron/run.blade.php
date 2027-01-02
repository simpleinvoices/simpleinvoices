@foreach(array_filter(\Illuminate\Support\Arr::flatten($message)) as $line)
<p>{{ $line }}</p>
@endforeach
