// Modal functions
function openModal(modalId) {
  document.getElementById(modalId).style.display = "block";
}

function closeModal(modalId) {
  document.getElementById(modalId).style.display = "none";

  // Reset form if it exists
  const form = document.querySelector(`#${modalId} form`);
  if (form) {
    form.reset();

    // Reset readonly fields
    const readonlyInputs = form.querySelectorAll("input[readonly]");
    readonlyInputs.forEach((input) => (input.value = ""));

    // Reset additional info
    const stokInfo = document.getElementById("stokInfo");
    if (stokInfo) stokInfo.textContent = "";
  }
}

// Close modal when clicking outside
window.onclick = function (event) {
  const modals = document.querySelectorAll(".modal");
  modals.forEach((modal) => {
    if (event.target == modal) {
      modal.style.display = "none";
    }
  });
};

// Edit item function for data-barang.php
function editItem(item) {
  document.getElementById("editId").value = item.id;
  document.getElementById("editNama").value = item.nama;
  document.getElementById("editHarga").value = item.harga;
  document.getElementById("editStok").value = item.stok;
  openModal("editModal");
}

// Delete item function
function deleteItem(id, nama) {
  if (confirm(`Apakah Anda yakin ingin menghapus "${nama}"?`)) {
    document.getElementById("deleteId").value = id;
    document.getElementById("deleteForm").submit();
  }
}

// Format number input
function formatNumberInput(input) {
  let value = input.value.replace(/[^\d]/g, "");
  input.value = value;
}

// Validate form before submit
function validateForm(form) {
  const requiredInputs = form.querySelectorAll(
    "input[required], select[required]"
  );
  let isValid = true;

  requiredInputs.forEach((input) => {
    if (!input.value.trim()) {
      input.style.borderColor = "#dc3545";
      isValid = false;
    } else {
      input.style.borderColor = "#e1e5e9";
    }
  });

  return isValid;
}

// Auto-hide alerts after 5 seconds
document.addEventListener("DOMContentLoaded", function () {
  const alerts = document.querySelectorAll(".alert");
  alerts.forEach((alert) => {
    setTimeout(() => {
      alert.style.opacity = "0";
      setTimeout(() => {
        alert.style.display = "none";
      }, 300);
    }, 5000);
  });
});

// Add animation to stat cards
document.addEventListener("DOMContentLoaded", function () {
  const statCards = document.querySelectorAll(".stat-card");
  statCards.forEach((card, index) => {
    setTimeout(() => {
      card.style.opacity = "0";
      card.style.transform = "translateY(20px)";
      card.style.transition = "all 0.5s ease";

      setTimeout(() => {
        card.style.opacity = "1";
        card.style.transform = "translateY(0)";
      }, 100);
    }, index * 100);
  });
});

// Smooth scroll for navigation
document.querySelectorAll('a[href^="#"]').forEach((anchor) => {
  anchor.addEventListener("click", function (e) {
    e.preventDefault();

    const target = document.querySelector(this.getAttribute("href"));
    if (target) {
      target.scrollIntoView({
        behavior: "smooth",
        block: "start",
      });
    }
  });
});

// Add loading state to buttons
function addLoadingState(button) {
  const originalText = button.textContent;
  button.textContent = "Loading...";
  button.disabled = true;

  return function () {
    button.textContent = originalText;
    button.disabled = false;
  };
}

// Handle form submissions with loading state
document.addEventListener("DOMContentLoaded", function () {
  const forms = document.querySelectorAll("form");
  forms.forEach((form) => {
    form.addEventListener("submit", function (e) {
      const submitButton = form.querySelector('button[type="submit"]');
      if (submitButton && validateForm(form)) {
        addLoadingState(submitButton);
      } else if (submitButton && !validateForm(form)) {
        e.preventDefault();
        alert("Mohon lengkapi semua field yang diperlukan!");
      }
    });
  });
});

// Add responsive table functionality
function makeTablesResponsive() {
  const tables = document.querySelectorAll("table");
  tables.forEach((table) => {
    if (window.innerWidth <= 768) {
      table.classList.add("mobile-table");
    } else {
      table.classList.remove("mobile-table");
    }
  });
}

window.addEventListener("resize", makeTablesResponsive);
document.addEventListener("DOMContentLoaded", makeTablesResponsive);

// Add confirmation for destructive actions
document.addEventListener("DOMContentLoaded", function () {
  const dangerButtons = document.querySelectorAll(".btn-danger");
  dangerButtons.forEach((button) => {
    if (!button.onclick && !button.getAttribute("onclick")) {
      button.addEventListener("click", function (e) {
        if (!confirm("Apakah Anda yakin ingin melanjutkan aksi ini?")) {
          e.preventDefault();
        }
      });
    }
  });
});

// Add hover effect to table rows
document.addEventListener("DOMContentLoaded", function () {
  const tableRows = document.querySelectorAll("tbody tr");
  tableRows.forEach((row) => {
    row.addEventListener("mouseenter", function () {
      this.style.backgroundColor = "#f8f9fa";
    });

    row.addEventListener("mouseleave", function () {
      this.style.backgroundColor = "";
    });
  });
});
