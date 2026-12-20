/*
 * This code is used to change the sections dynamically by reading the anchor tag in the url.
 * home.css hides the sections that are not the default one before this script runs: their product
 * pictures (loading="lazy") are then only downloaded when the section is opened.
 */
function getAnchor() {
    let urlParts = document.URL.split('#');

    return (urlParts.length > 1) ? urlParts[1] : null;
}

function selectSection() {
    let currentAnchor = getAnchor();
    let sections = document.getElementsByClassName('linked-section');
    let found = false;

    for(let i = 0; i < sections.length; i++) {
        let selected = currentAnchor && sections[i].id == currentAnchor;
        if(selected) found = true;
        sections[i].style.display = selected ? 'block' : 'none';
    }

    if(!found) {
        // No section selected -> showing the default section
        document.getElementsByClassName('default-linked-section')[0].style.display = 'block';
    }
}

// The script is at the end of the page: the sections already exist
selectSection();

// Change the section when the url changes
window.addEventListener("hashchange", selectSection);
