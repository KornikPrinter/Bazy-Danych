document.addEventListener('dragstart', event => {
    if (event.target.tagName === 'IMG') {
        event.dataTransfer.clearData();
        event.dataTransfer.setData('text/plain', event.target.alt);
    }
});

const inputSearch = document.getElementById('navbar-search');
inputSearch.addEventListener('dragover', event => {
    event.preventDefault();
});

inputSearch.addEventListener('drop', event => {
    event.preventDefault();
    inputSearch.value = event.dataTransfer.getData('text/plain');
});
