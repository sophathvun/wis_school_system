@extends('layouts.app')
@section('title','GEP Student ID Cards (QR)')
@section('content')
@vite(['resources/css/pages/student-id-card-qr.css','resources/css/pages/gep-promotion.css','resources/js/gepIdCards.js'])
@include('gep._id-card-content')
@endsection
