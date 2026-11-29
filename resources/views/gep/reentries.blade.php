@extends('layouts.app')
@section('title','GEP Student Re-Entry')
@section('content')
@vite(['resources/css/pages/gep-promotion.css','resources/js/gepReentry.js'])
@include('gep._reentry-content')
@endsection
