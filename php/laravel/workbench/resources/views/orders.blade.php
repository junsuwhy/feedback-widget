@extends('workbench::layout')

@section('title', '訂單管理')

@section('content')
    <div class="card">
        <h1>訂單管理</h1>
        <table>
            <thead>
            <tr><th>編號</th><th>訂購人</th><th>電話</th><th>金額</th><th>狀態</th></tr>
            </thead>
            <tbody>
            @foreach ([
                ['#1012', '林小美', '0912-345-678', 'NT$ 1,280', '已付款'],
                ['#1011', '張志明', '0987-654-321', 'NT$ 640', '待出貨'],
                ['#1010', '黃淑芬', '0933-111-222', 'NT$ 2,150', '已取消'],
            ] as [$no, $name, $phone, $amount, $status])
                <tr>
                    <td>{{ $no }}</td>
                    <td>{{ $name }}</td>
                    <td data-feedback-mask>{{ $phone }}</td>
                    <td>{{ $amount }}</td>
                    <td><span class="tag">{{ $status }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
