@extends('layouts.mail')

@section('content')
    <table width="640" cellpadding="0" cellspacing="0" border="0"
        style="max-width:640px; width:100%; font-family:Verdana, Geneva, Tahoma, sans-serif;" bgcolor="#FFFFFF">
        <tr>
            <td style="padding:12px; color:#ffffff; background-color:darkgreen;">
                <h3 style="margin:0;">GAMMA Dental Scan</h3>
            </td>
        </tr>
        <tr>
            <td style="padding:20px; text-align:left;">
                <p><strong>Dear {{ $recipientName }},</strong></p>
                <p>{{ $heading }}</p>
                <table border="0" cellpadding="6" cellspacing="0" style="border:1px solid #ddd; width:100%;">
                    <tr><td><strong>Request No.</strong></td><td>{{ $info['rqNum'] }}</td></tr>
                    <tr><td><strong>Patient</strong></td><td>{{ $info['patientName'] }}</td></tr>
                    <tr><td><strong>Doctor</strong></td><td>{{ $info['doctorName'] }}</td></tr>
                    <tr><td><strong>Status</strong></td><td>{{ $info['status'] }}</td></tr>
                </table>
                <p style="margin-top:20px;">
                    <a href="{{ $info['url'] }}" style="background:darkgreen; color:#fff; padding:10px 18px; text-decoration:none; border-radius:4px;">View request</a>
                </p>
                <p style="color:#888; font-size:12px;">GAMMA Dental Scan</p>
            </td>
        </tr>
    </table>
@endsection
