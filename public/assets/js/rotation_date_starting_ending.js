var current_rotation;

function myFunction(x) {
    console.log(x);
    current_rotation = JSON.parse(x);
    console.log(current_rotation.start_date + "\n" + current_rotation.end_date);
    $('#date_picker').attr('min', current_rotation.start_date);
    $('#date_picker').attr('max', current_rotation.end_date);
}
