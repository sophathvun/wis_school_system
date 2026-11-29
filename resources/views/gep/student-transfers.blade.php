@extends('layouts.app')
@section('title','GEP Student Transfer')
@section('content')
@vite(['resources/css/pages/gep-promotion.css','resources/js/gepStudentTransfer.js'])
@include('gep._student-transfer-content')
@endsection
