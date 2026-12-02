const signInForm = document.getElementById("signInForm");
const signUpForm = document.getElementById("signUpForm");

function showSignUp() {
    signInForm.style.display = "none";
    signUpForm.style.display = "flex";
}

function showSignIn() {
    signUpForm.style.display = "none";
    signInForm.style.display = "flex";
}

let forgotEmail = "";
const simulatedCode = "0000";

function openForgot(e) {
    e.preventDefault();
    document.getElementById("forgotOverlay").classList.add("open");
}

function closeForgot() {
    document.getElementById("forgotOverlay").classList.remove("open");
    // reset back to step 1
    document.getElementById("forgotStep1").style.display = "block";
    document.getElementById("forgotStep2").style.display = "none";
    document.getElementById("forgotStep3").style.display = "none";
    document.getElementById("forgotEmail").value = "";
    document.getElementById("forgotNewPass").value = "";
    document.getElementById("forgotConfirmPass").value = "";
    document.getElementById("forgotEmailError").classList.remove("show");
    document.getElementById("forgotPassError").classList.remove("show");
}

const today = new Date().toISOString().split("T")[0];
document.querySelector('input[name="licenseExpiry"]').min = today;

function submitForgotEmail() {
    const email = document.getElementById("forgotEmail").value.trim();
    const errEl = document.getElementById("forgotEmailError");
    errEl.classList.remove("show");

    if (!email || !email.includes("@")) {
        errEl.textContent = "Please enter a valid email.";
        errEl.classList.add("show");
        return;
    }

    fetch("forgotPassword.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: "action=check&email=" + encodeURIComponent(email)
    })
    .then(r => r.json())
    .then(res => {
        if (res.found) {

    forgotEmail = email;

    document.getElementById("verifySentMessage").textContent =
        "Verification code sent to " + email + ".";

    document.getElementById("forgotStep1").style.display = "none";
    document.getElementById("forgotStep2").style.display = "block";
}
    });
}

function verifyCode(){

    const entered =
        document.getElementById("verifyCode").value.trim();

    const error =
        document.getElementById("verifyError");

    error.classList.remove("show");


    if(entered === simulatedCode){

        document.getElementById("forgotStep2").style.display = "none";
        document.getElementById("forgotStep3").style.display = "block";

    }
    else{

        error.classList.add("show");

    }
}

function submitNewPassword() {
    const newPass     = document.getElementById("forgotNewPass").value.trim();
    const confirmPass = document.getElementById("forgotConfirmPass").value.trim();
    const errEl       = document.getElementById("forgotPassError");
    errEl.classList.remove("show");

    if (!newPass) {
        errEl.textContent = "Please enter a new password.";
        errEl.classList.add("show");
        return;
    }

    if (newPass !== confirmPass) {
        errEl.textContent = "Passwords do not match.";
        errEl.classList.add("show");
        return;
    }

    fetch("forgotPassword.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: "action=reset&email=" + encodeURIComponent(forgotEmail) + "&password=" + encodeURIComponent(newPass)
    })
    .then(r => r.json())
    .then(res => {
        if (res.success) {
            document.getElementById("forgotStep3").style.display = "none";
            document.getElementById("forgotStep4").style.display = "block";
        } else {
            errEl.textContent = "Something went wrong. Please try again.";
            errEl.classList.add("show");
        }
    });
}


// Close on overlay click
document.getElementById("forgotOverlay").addEventListener("click", function(e) {
    if (e.target === this) closeForgot();
});

// Client-side email sanity check before form submits
document.addEventListener("DOMContentLoaded", function () {

    const loginBtn   = document.getElementById("loginBtn");
    const emailInput = document.getElementById("emailInput");
    const emailError = document.getElementById("emailError");
    const passError  = document.getElementById("passError");
    const passInput  = document.getElementById("passInput");
    const signUpForm = document.querySelector('#signUpForm form');
    const signUpPass = document.getElementById('signUpPassInput');
    const signUpPassError = document.getElementById('signUpPassError');
    const signUpConfirmPass = document.getElementById('signUpConfirmPassInput');
    const signUpConfirmPassError = document.getElementById('signUpConfirmPassError');

    if (!loginBtn) return;

    signUpForm.addEventListener('submit', function(e) {
    const password = signUpPass.value;
    const confirmPassword = signUpConfirmPass.value;
    const regex = /^(?=.*[A-Z])(?=.*[^a-zA-Z0-9])(?=.{8,})/;

    signUpPassError.classList.remove('show');
    signUpConfirmPassError.classList.remove('show');

    if (!regex.test(password)) {
        e.preventDefault(); 
        signUpPassError.classList.add('show'); // Show the error div
        return;
    }

    if (password !== confirmPassword) {
        e.preventDefault();
        signUpConfirmPassError.classList.add('show');
        return;
    }
    });

    loginBtn.closest("form").addEventListener("submit", function (e) {
        let valid = true;

        emailError.classList.remove("show");
        passError.classList.remove("show");

        const email = emailInput.value.trim();
        if (!email || !email.includes("@")) {
            emailError.classList.add("show");
            valid = false;
        }

        if (!passInput.value.trim()) {
            passError.classList.add("show");
            valid = false;
        }

        if (!valid) {
            e.preventDefault();
            return;
        }

        loginBtn.textContent = "Signing in…";
        loginBtn.classList.add("loading");
    });
});

document.addEventListener("DOMContentLoaded", function () {

    const roleInputs = document.querySelectorAll('input[name="role"]');

    const agentFields = document.getElementById("agentFields");

    const licenseInput = document.getElementById("licenseInput");

    function updateForm() {

        const role = document.querySelector('input[name="role"]:checked').value;

        if (role === "agent") {

            agentFields.style.display = "block";

            licenseInput.required = true;

        } else {

            agentFields.style.display = "none";

            licenseInput.required = false;
            licenseInput.value = "";
        }
    }

    roleInputs.forEach(r => r.addEventListener("change", updateForm));

    updateForm(); // init on load
});

const requirementInput = document.getElementById("requirementInput");
const preview = document.getElementById("filePreview");
const status = document.getElementById("fileStatus");

if (requirementInput) {

    requirementInput.addEventListener("change", function () {

        preview.innerHTML = "";

        if (!this.files.length) {
            status.textContent = "No file selected";
            return;
        }

        const file = this.files[0];

        status.textContent = "1 file selected";

        preview.innerHTML = `
            <div class="file-preview">
                <div class="file-preview-left">
                    <i class='bx ${
                        file.type === "application/pdf"
                        ? "bxs-file-pdf"
                        : "bxs-image"
                    }'></i>

                    <span class="file-preview-name">
                        ${file.name}
                    </span>
                </div>

                <button type="button" class="file-remove">
                    <i class='bx bx-x'></i>
                </button>
            </div>
        `;

        preview.querySelector(".file-remove").onclick = function(){

            requirementInput.value = "";

            preview.innerHTML = "";

            status.textContent = "No file selected";
        };

    });

}