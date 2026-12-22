<script src="https://cdn.tailwindcss.com"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<script>
    tailwind.config = {
        theme: {
            extend: {
                fontFamily: {
                    sans: ['"Plus Jakarta Sans"', 'sans-serif']
                },
                colors: {
                    primary: '#002B58',
                    secondary: '#3770BF',
                    accent: '#5B758C',
                    support: '#91B5FF',
                    surface: '#F5F5F5',
                    brandOrange: '#FF7A00',
                },
                boxShadow: {
                    'soft': '0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03)',
                    'pop': '0 10px 25px -3px rgba(0, 43, 88, 0.1), 0 4px 6px -2px rgba(0, 43, 88, 0.05)',
                    'pop-hover': '0 20px 35px -5px rgba(0, 43, 88, 0.15), 0 10px 15px -5px rgba(0, 43, 88, 0.1)',
                }
            }
        }
    }
</script>

<style>
    body {
        background-color: #F1F5F9;
        font-family: 'Plus Jakarta Sans', sans-serif;
        color: #002B58;
    }
</style>
