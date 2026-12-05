@extends('layouts.student')

@section('title', 'My Learning Modality')
@php $activeNav = 'modality'; @endphp

@section('content')
    @include('partials.modality-report', ['indexRoute' => route('student.modality.index')])
@endsection
