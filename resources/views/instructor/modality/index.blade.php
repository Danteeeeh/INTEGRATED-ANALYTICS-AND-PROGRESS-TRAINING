@extends('layouts.instructor')

@section('title', 'Learning Modality')
@php $activeNav = 'modality'; @endphp

@section('content')
    @include('partials.modality-report', ['indexRoute' => route('instructor.modality.index')])
@endsection
