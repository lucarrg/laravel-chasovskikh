@extends('layout')
@section('content')

  <ul class="list-group mb-3">
    @foreach($errors->all() as $error)
        <li class="list-group-item list-group-item-danger">{{$error}}</li>
    @endforeach
  </ul>
<form action="/comment/update/{{$comment->id}}" method="POST">
  @METHOD("PUT")
  @CSRF
  <div class="mb-3">
    <label for="text" class="form-label">Edit comment</label>
    <textarea name="text" id="text" class="form-control">{{$comment->text}}</textarea>
  </div>
  <button type="submit" class="btn btn-primary">Update</button>
</form>
@endsection