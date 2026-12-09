<?php
session_unset(); session_destroy();
session_start(); flash('You have signed out.');
redirect('login');
