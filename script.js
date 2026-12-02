// script.js: handles medication outcome records using ajax to update the information without reloading the entire page

// helper function: sends a http request to a PHP page
// url is the destination of the request
// options contains additional request settings
// returns a promise which updates later with the results
async function requestPage(url, options = {}) {
    // sends an http request to the specified url using fetch
    // await waits for the server to respond before continuing
    const response = await fetch(url, {
        ...options,                     // additional request settings - variable passed through
        credentials: 'same-origin',     // session cookies for requests to the same website
        cache: 'no-store'               // prevents the browser from using or storing a cached response
    });
    // checks if the server has redirected the request to the login page
    // means that the user's session is no longer valid
    if (new URL(response.url).pathname.endsWith('/login.php')) {
        // redirect to login page
        window.location.assign(response.url);
        // throw an error and stop function
        throw new Error('Session expired.');
    }
    // checks if the server returned an unsuccessful HTTP response
    if (!response.ok) {
        // throws an error with the HTTP response status code
        throw new Error('Request failed (' + response.status + ').');
    }
    // get the HTML content returned by the server
    // converts the HTML text into a document object so individual elements can be accessed
    return new DOMParser().parseFromString(await response.text(), 'text/html');
}

// tracks if a medication outcome is currently being saved
// prevents multiple medication forms from being submitted at the same time
let saving = false;
// listens for form submissions on the current webpage
// async allows asynchronous requests to be performed inside the function
// event: variable containing info about the event that occured
document.addEventListener('submit', async event => {
    // indentifying which form was submitted
    const form = event.target;
    // check if the submitted form is a medication dispensing form
    if (!form.matches('.dispense-form')) {
        return;
    }
    // get the medication card with the data admin id
    // form.closest: js function for pattern matching
    const card = form.closest('[data-admin-id]');
    // resident selection card within the round-layout -> to update pending dose count
    // queryselector: returns the first matching element
    const residents = document.querySelector('.round-layout > section');
    // feedback section -> for messages to be displayed after saving
    const feedback = document.getElementById('round-feedback');
    // get the selected medication outcome from the options
    // used to generate confirmation message
    const status = form.elements.status.value;
    // checking if any of the HTML elements are missing
    if (!card || !residents || !feedback) {
        // displays a confirmation prompt before allowing normal form submission
        if (!window.confirm('Record this medication as ' + status + '?')) {
            // prevents form submission if the practitioner selects cancel
            event.preventDefault();
        }
        return;
    }
    // stop the browser from submitting the form and refreshing the page
    event.preventDefault();
    // prevents submission if another medication is currently being saved
    // displays a confirmation prompt and stops submission if the practitioner selects cancel
    if (saving || !window.confirm(
        'Record this medication as ' + status + '? This cannot be changed on this page.'
    )) {
        return;
    }
    // collect the information from the input fields within an html form
    // to be sent to dispense_save.php using POST
    const data = new FormData(form);
    // get all medication form submit buttons and converts the result into an array
    const buttons = [...document.querySelectorAll('.dispense-form button[type="submit"]')];
    // get the submit button belonging to the current medication form
    const button = form.querySelector('button[type="submit"]');
    // indicating that a medication outcome is currently being saved
    saving = true;
    // disabling other medication submit buttins to prevent repeated submissions
    // b acts as a temp parameter representing the current button being processed
    buttons.forEach(b => b.disabled = true);
    // check to see if the submit button was successfully located
    if (button) {
        // changes the button text to indicate that the outcome is being saved
        button.textContent = 'Saving...';
    }
    // storing existing refusal messages -> so it can stay on the page even when another medication is given
    const previousNotices = [...feedback.querySelectorAll('.refusal-notice')];
    // temp message to display as the medication outcome is being saved
    // displayed at the top of page
    feedback.textContent = 'Saving medication outcome...';
    // attempts to submit the medication outcome and update the webpage
    try {
        // using helper function: sends the medication form data to its action url using POST
        // waits for the server to return the updated dispensing page
        const page = await requestPage(form.action, {
            method: 'POST',
            body: data
        });
        // find matching med cards
        // page.queryselect: search the new html page with data admin id
        // storing the medication cards as an array
        // loop to find the med card with matching admin id in the new and old page
        const updatedCard = [...page.querySelectorAll('[data-admin-id]')]
            .find(item => item.dataset.adminId === card.dataset.adminId);
        // get the updated resident selection section -> with the new pending dose value updated
        const updatedResidents = page.querySelector('.round-layout > section');
        // get the updated feedback section with the result of the submission
        const updatedFeedback = page.getElementById('round-feedback');
        // checks that all required sections exist in the returned html
        // also checks that the updated feedback section contains a message and removes whitespace
        if (!updatedCard || !updatedResidents || !updatedFeedback || !updatedFeedback.textContent.trim()) {
            // throws an error if the returned page cannot be used to confirm the outcome
            throw new Error('Could not verify the saved outcome.');
        }
        // check the updated med card no longer has the dispense-form element
        // means the medication record is no longer pending and has been saved
        if (!updatedCard.querySelector('.dispense-form')) {
            // replaces the original med card with the updated med card
            card.replaceWith(updatedCard);
        }
        // replaces the resident selection section with the updated version
        residents.replaceWith(updatedResidents);
        // replaces the feedback content with the updated messages
        // .replacechildren(): replaces existing content inside the html element not the entire container
        // .childnodes(): gets the contents inside the returned feedback
        // ...previousnotices: restores the previous refusal notifications under updated message
        feedback.replaceChildren(...updatedFeedback.childNodes, ...previousNotices);
    } catch (error) {
        // displays a warning instructing the practitioner to check the medication record
        feedback.textContent = 'Could not confirm the outcome. Reload the round and check the record before retrying.';
        // restores previous refusal notifications under error message
        feedback.append(...previousNotices);
    // executes after the try or catch block regardless of whether the request was successful
    } finally {
        // resetting the variable as the medication outcome has been saved
        saving = false;
        // re-enable the original medication submit buttons
        buttons.forEach(b => b.disabled = false);
        // checks if the original submit button exists
        if (button) {
            // restores the text on original button
            button.textContent = 'Save outcome';
        }
    }
});