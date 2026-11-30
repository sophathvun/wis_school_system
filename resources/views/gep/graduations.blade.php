@extends('layouts.app')
@section('title','GEP Student Graduation')
@section('content')
@vite(['resources/css/pages/gep-promotion.css','resources/js/gepGraduation.js'])
@include('gep._graduation-content')
@endsection
