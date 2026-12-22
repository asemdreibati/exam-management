{{-- Columns of the exam program tables: the day, then one column per study year. --}}
<thead>
    <tr>
        <td align="center" height="100" width="5%"><br><b>Day/Period</b></td>
        @foreach (['I' => 'One Year', 'II' => 'Two Year', 'III' => 'Three Year', 'IV' => 'Fourth Year', 'V' => 'Fifth Year'] as $numeral => $year_name)
            <td align="center" height="100" width="19%"><b>{{ $numeral }}<br>{{ $year_name }}</b></td>
        @endforeach
    </tr>
</thead>
