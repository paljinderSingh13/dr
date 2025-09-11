import Swal from "sweetalert2";

export function successAlert(message) {
  return Swal.fire({
    icon: "success",
    title: "Success",
    text: message,
    timer: 2000,
    showConfirmButton: false,
    // toast: true,
    //  position: "top-end",
  });
}

export function errorAlert(message) {
  return Swal.fire({
    icon: "error",
    title: "Error",
    text: message,
    timer: 3000,
    showConfirmButton: true,
  });
}

export function warningAlert(message) {
  return Swal.fire({
    icon: "warning",
    title: "Warning",
    text: message,
    confirmButtonText: "Ok",
  });
}

export function confirmAlert(message, confirmText = "Yes, delete it!") {
  return Swal.fire({
    icon: "warning",
    title: "Are you sure?",
    text: message,
    showCancelButton: true,
    confirmButtonText: confirmText,
    cancelButtonText: "Cancel",
    reverseButtons: true,
  });
}
