<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Weekly Applications Report</title>
</head>

<body>
    <h1>Weekly Applications Report</h1>

    <p>Hello {{ $companyName }},</p>

    <p>Here is your applications summary for {{ $period }}:</p>

    <table border="1" cellpadding="10" cellspacing="0">
        <thead>
            <tr>
                <th>Status</th>
                <th>Count</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>New Applications</td>
                <td>{{ $report['submitted'] }}</td>
            </tr>
            <tr>
                <td>Under Review</td>
                <td>{{ $report['under_review'] }}</td>
            </tr>
            <tr>
                <td>Interviews</td>
                <td>{{ $report['interview'] }}</td>
            </tr>
            <tr>
                <td>Accepted</td>
                <td>{{ $report['accepted'] }}</td>
            </tr>
            <tr>
                <td>Rejected</td>
                <td>{{ $report['rejected'] }}</td>
            </tr>
        </tbody>
    </table>

    <p>This report includes applications submitted during the last 7 days.</p>

    <p>Regards,<br>Forsa Job Board</p>
</body>

</html>