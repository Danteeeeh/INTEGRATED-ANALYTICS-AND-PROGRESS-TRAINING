@extends('layouts.admin')

@section('title', 'Learning Modality')
@php $activeNav = 'modality'; @endphp

@section('content')
    @include('partials.modality-report', ['indexRoute' => route('admin.modality.index')])
@endsection
