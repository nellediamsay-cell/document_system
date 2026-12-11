<?php
include "db.php"; 

$settings = $conn->query("SELECT * FROM site_settings WHERE id=1")->fetch_assoc();
$school_logo = $settings['logo'];
$school_name = $settings['school_name'];
$department_logo = $settings['department_logo'];
$department_name = $settings['department_name'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Landing Page</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
    *{
        padding: 0;
        margin: 0;
        box-sizing: border-box;
        text-decoration: none;
        font-family: 'Poppins', sans-serif;
    }

    body {
      width: 100%;
      min-height: 100vh;
    }
     
   .page {
      position: relative;
      width: 100%;
      min-height: 100vh;
      background: url(img/White\ page\ with\ blue\ arrows\ technology\ background\ vector\ illustration\ for\ business\ design\ _\ Premium\ AI-generated\ image.jpeg) no-repeat center/cover;
      overflow: hidden;
    }

    .page::before {
      content: "";
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: inherit;
      filter: blur(3px);
      transform: scale(1.05); 
      z-index: 1;
    }

    .page > * {
      position: relative;
      z-index: 2; 
    }
    .header-line {
      display: flex;
      justify-content: center;
      align-items: center;
      gap: 60px;
      padding: 40px 20px;
      flex-wrap: wrap;
    }

    .header-item {
      display: flex;
      align-items: center;
      gap: 15px;
    }

    .header-item img {
      width: 90px;
      height: auto;
    }

    .header-item span {
      font-size: 20px;
      font-weight: 600;
      color: #000;
      white-space: nowrap;
      font-family: 'Times New Roman', Times, serif;
    }

    .texth2 {
      text-align: center;
      margin: 60px auto 20px;
      max-width: 1000px;
      padding: 0 20px;
    }

    .title h2 {
      font-size: 5em;
      font-weight: 700;
      color: #242424;
      margin-bottom: 10px;
    }

    .title p {
      font-size: 1em;
      color: #444;
      line-height: 1.6;
    }

    .button-wrapper {
      display: flex;
      justify-content: center;
      align-items: center;
      margin-top: 125px;
      flex-direction: column;
    }

    .btn-outline {
      background: transparent;
      color: #0623c5;
      border: 2px solid #007BFF;
      padding: 12px 40px;
      font-size: 18px;
      border-radius: 50px;
      cursor: pointer;
      transition: all 0.3s ease;
    }

    .btn-outline:hover {
      background: #007BFF;
      color: #fff;
    }

    .button-wrapper p {
      font-size: 13px;
      color: #555;
      font-style: italic;
      margin-top: 10px;
      text-align: center;
    }

  
    .contact-section {
      background: #f6ffed;
      text-align: center;
      padding: 50px 20px;
    }

    .contact-section h2 {
      font-size: 24px;
      margin-bottom: 15px;
      color: black;
    }

    .contact-section p {
      font-size: 16px;
      margin-bottom: 30px;
      color: #333;
    }

    .contact-buttons {
      display: flex;
      justify-content: center;
      gap: 15px;
      flex-wrap: wrap;
    }

    .contact-buttons a {
      text-decoration: none;
      color: #333;
      font-size: 16px;
      padding: 12px 25px;
      border: 1px solid #6dbd46;
      border-radius: 25px;
      transition: 0.3s;
      display: inline-block;
      font-weight: bold;
    }

    .contact-buttons a:hover {
      background: #6dbd46;
      color: #fff;
    }

    .note {
      font-size: 13px;
      margin-top: 10px;
      color: #666;
    }


    .footer {
      background: #000;
      color: #fff;
      padding: 30px 20px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
    }

    .footer-left {
      display: flex;
      align-items: center;
      gap: 15px;
    }

    .footer-left img {
      width: 70px;
      height: auto;
    }

    .footer-links {
      display: flex;
      flex-direction: column;
      font-size: 14px;
    }

    .footer-links a {
      color: #fff;
      text-decoration: none;
      margin-bottom: 5px;
    }

    .footer-links a:hover {
      text-decoration: underline;
    }

    .footer-contact {
      font-size: 14px;
      margin-top: 10px;
      color: #6dbd46;
    }

    .footer-right {
      text-align: right;
      font-size: 14px;
    }

    .social-icons {
      margin-top: 15px;
      display: flex;
      gap: 10px;
      justify-content: flex-end;
    }

    .social-icons a {
      background: #333;
      color: #fff;
      padding: 10px;
      border-radius: 50%;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 16px;
      transition: 0.3s;
    }

    .social-icons a:hover {
      background: #6dbd46;
    }

    @media (max-width: 768px) {
      .header-line {
        flex-direction: column;
        gap: 20px;
        padding: 20px;
        align-items: center;
        text-align: center;
      }
      .header-item {
        flex-direction: column;
        align-items: center;
      }
      .header-item img {
        width: 80px;
      }
      .header-item span {
        font-size: 16px;
      }
      .texth2 {
        margin-top: 20px;
      }
    }
</style>
</head>
<body>
<div class="page">
    <div class="header-line">
        <div class="header-item left">
            <img src="<?php echo $school_logo; ?>" alt="School Logo">
            <span><?php echo $school_name; ?></span>
        </div>
        <div class="header-item right">
            <img src="<?php echo $department_logo; ?>" alt="Department Logo">
            <span><?php echo $department_name; ?></span>
        </div>
    </div>

    <div class="texth2">
        <div class="title">
            <h2>Web-based Academic Document Request And Scheduling System</h2>
            <p>Get your documents faster and easier with just a few clicks.</p>
        </div>
    </div>

    <div class="button-wrapper">
        <button class="btn-outline" onclick="goToPage()">Get Started</button>
        <p>Click the button above to proceed.</p>
    </div>
</div>

<section class="contact-section">
    <h2>Contact Us</h2>
    <p>We are here to assist you every step of the way. For questions, follow-ups, and other concerns, you may reach us through the following channels:</p>
    <div class="contact-buttons">
        <a href="">Email us at SRC@gmail.com</a>
        <a href="">Call us at 00000000000</a>
    </div>
    <p class="note">* Available from Monday to Saturday, 8am to 5pm, except holidays.</p>
</section>

<footer class="footer">
    <div class="footer-left">
        <img src="<?php echo $school_logo; ?>" alt="School Logo">
        <div class="footer-links">
            <a href="#">About Us</a>
            <a href="#">Contact Us</a>
            <div class="footer-contact">
                📧 SRC@gmail.com <br>
                ☎ 00000000000
            </div>
        </div>
    </div>

    <div class="footer-right">
        <div class="social-icons">
            <a href="#"><i class="fab fa-facebook-f"></i></a>
            <a href="#"><i class="fab fa-instagram"></i></a>
            <a href="#"><i class="fab fa-twitter"></i></a>
            <a href="#"><i class="fab fa-youtube"></i></a>
            <a href="#"><i class="fab fa-linkedin-in"></i></a>
        </div>
    </div>
</footer>

<script>
function goToPage() {
    window.location.href = "home2.html";
}
</script>
</body>
</html>
