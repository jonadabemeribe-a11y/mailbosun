{{-- User menu: who is signed in and what they are allowed to do. --}}
@php($user = auth()->user())
<div class="mg-user-role">
    <span>{{ $user->email }}</span>
    <span class="mg-tag on">{{ $user->roleName() }}</span>
</div>
