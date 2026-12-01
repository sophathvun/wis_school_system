@extends('layouts.app')
@section('title','GEP Student Withdrawal')
@section('content')
@vite(['resources/css/pages/gep-promotion.css','resources/css/pages/gep-withdrawal.css','resources/js/gepWithdrawal.js'])
@include('gep._withdrawal-content')
@endsection
